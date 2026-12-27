<?php

declare(strict_types=1);

namespace HiTechCloud\Reseller\Tests;

use HiTechCloud\Reseller\Tests\Support\MockApi;
use HiTechCloud\Reseller\Tests\Support\WhmcsDb;
use HiTechCloud\Reseller\Whmcs\ClientFactory;
use HiTechCloud\Reseller\Whmcs\Links;
use HiTechCloud\Reseller\Whmcs\Settings;
use PHPUnit\Framework\TestCase;

/** Drives the WHMCS registrar entry points of modules/registrars/hitechcloud against a mocked User API. */
final class RegistrarTest extends TestCase
{
    private MockApi $api;

    protected function setUp(): void
    {
        WhmcsDb::reset();
        Settings::forget();
        $this->api = new MockApi();
        ClientFactory::setTestHandler($this->api->handler(), static function (): void {
        });
        $this->api->on('GET /domain/order', ['tlds' => [
            ['id' => 11, 'tld' => '.com', 'periods' => [['period' => 1, 'register' => '300000', 'transfer' => '300000', 'renew' => '320000', 'redemption' => '0'], ['period' => 2, 'register' => '600000', 'transfer' => '0', 'renew' => '640000']]],
            ['id' => 12, 'tld' => '.vn', 'periods' => [['period' => 1, 'register' => '750000', 'transfer' => '0', 'renew' => '480000']]],
        ]]);
    }

    protected function tearDown(): void
    {
        ClientFactory::setTestHandler(null);
    }

    /** @return array<string, mixed> */
    private function params(array $extra = []): array
    {
        return $extra + [
            'APIToken' => 'hbuat_testtokentesttoken',
            'Environment' => 'ote',
            'AutoPay' => 'on',
            'CreateContacts' => 'on',
            'domainid' => 31,
            'userid' => 5,
            'sld' => 'example',
            'tld' => 'com',
            'domainname' => 'example.com',
            'regperiod' => 2,
            'ns1' => 'ns5.hitechcloud.vn',
            'ns2' => 'ns6.hitechcloud.vn',
            'firstname' => 'Test',
            'lastname' => 'Reseller',
            'companyname' => '',
            'email' => 'owner@example.com',
            'address1' => '1 Street',
            'city' => 'Ha Noi',
            'state' => 'Ha Noi',
            'postcode' => '100000',
            'countrycode' => 'VN',
            'phonenumberformatted' => '+84.900000000',
            'additionalfields' => [],
        ];
    }

    public function testRegisterUsesLookupTldWhenTldListIsNotServed(): void
    {
        // Real gateway answer shape: "available" flag plus the TLD id/prices; the OTE sandbox
        // does not serve GET /domain/order.
        $this->api->on('GET /domain/order', static fn (): \GuzzleHttp\Psr7\Response => new \GuzzleHttp\Psr7\Response(404, ['Content-Type' => 'application/json'], '{"error":["item_not_found"]}'))
            ->on('POST /domain/lookup', ['success' => true, 'name' => 'example.com', 'available' => true, 'periods' => [['id' => '548', 'period' => '1', 'register' => '369000', 'transfer' => '369000', 'renew' => '369000']]])
            ->on('POST /contact', ['contact_id' => 801])
            ->on('POST /domain/order', ['order_num' => 'D9', 'invoice_id' => 5009, 'items' => [['id' => 700000039]]])
            ->on('POST /invoice/5009/credit', ['success' => true]);
        self::assertSame(['success' => true], hitechcloud_RegisterDomain($this->params()));
        self::assertSame(548, $this->api->bodyOf('POST /domain/order')['tld_id']);
    }

    public function testTakenDomainByAvailableFlag(): void
    {
        $this->api->on('POST /domain/lookup', ['success' => true, 'name' => 'example.com', 'available' => false, 'periods' => []]);
        self::assertStringContainsString('not available', hitechcloud_RegisterDomain($this->params())['error']);
        self::assertNotContains('POST /domain/order', $this->api->calls());
    }

    public function testRegisterCreatesContactOrdersAndPays(): void
    {
        $this->api->on('POST /domain/lookup', ['status' => 'ok'])
            ->on('POST /contact', ['contact_id' => 801])
            ->on('POST /domain/order', ['order_num' => 'D1', 'invoice_id' => 5001, 'items' => [['id' => 700000031]]])
            ->on('POST /invoice/5001/credit', ['success' => true]);
        self::assertSame(['success' => true], hitechcloud_RegisterDomain($this->params()));
        $body = $this->api->bodyOf('POST /domain/order');
        self::assertSame(['name' => 'example.com', 'years' => 2, 'action' => 'register', 'tld_id' => 11], array_intersect_key($body, array_flip(['name', 'years', 'action', 'tld_id'])));
        self::assertSame(['ns5.hitechcloud.vn', 'ns6.hitechcloud.vn'], $body['nameservers']);
        self::assertSame(801, $body['registrant']);
        self::assertArrayNotHasKey('password', (array) $this->api->bodyOf('POST /contact'));

        // Pressing Register again must not order twice.
        self::assertSame(['success' => true], hitechcloud_RegisterDomain($this->params()));
        self::assertCount(1, array_filter($this->api->calls(), static fn ($c) => $c === 'POST /domain/order'));
    }

    public function testRegisterUnavailableIsRefused(): void
    {
        $this->api->on('POST /domain/lookup', ['status' => 'registered']);
        self::assertStringContainsString('not available', hitechcloud_RegisterDomain($this->params())['error']);
        self::assertNotContains('POST /domain/order', $this->api->calls());
    }

    public function testUnpaidInvoiceIsAnError(): void
    {
        $this->api->on('POST /domain/lookup', ['status' => 'ok'])
            ->on('POST /contact', ['contact_id' => 801])
            ->on('POST /domain/order', ['order_num' => 'D1', 'invoice_id' => 5001, 'items' => [['id' => 700000031]]])
            ->on('POST /invoice/5001/credit', ['error' => ['Insufficient credit']]);
        $res = hitechcloud_RegisterDomain($this->params());
        self::assertStringContainsString('Insufficient credit', $res['error']);
    }

    public function testUnknownTldIsRefused(): void
    {
        $this->api->on('POST /domain/lookup', ['status' => 'ok'])->on('POST /contact', ['contact_id' => 801]);
        $res = hitechcloud_RegisterDomain($this->params(['domainname' => 'example.xyz', 'tld' => 'xyz']));
        self::assertStringContainsString('not offered', $res['error']);
    }

    public function testTransferSendsEpp(): void
    {
        $this->api->on('POST /contact', ['contact_id' => 801])
            ->on('POST /domain/order', ['order_num' => 'D2', 'invoice_id' => 5002, 'items' => [['id' => 700000032]]])
            ->on('POST /invoice/5002/credit', ['success' => true]);
        self::assertSame(['success' => true], hitechcloud_TransferDomain($this->params(['eppcode' => 'EPP-123'])));
        $body = $this->api->bodyOf('POST /domain/order');
        self::assertSame('transfer', $body['action']);
        self::assertSame('EPP-123', $body['epp']);
    }

    public function testManagementCalls(): void
    {
        Links::save(Links::DOMAIN, 31, 'ote', ['remote_id' => 700000031]);
        $this->api->on('GET /domain/700000031/ns', ['nameservers' => ['NS5.hitechcloud.vn', 'ns6.hitechcloud.vn']])
            ->on('PUT /domain/700000031/ns', ['success' => true])
            ->on('GET /domain/700000031/reglock', ['reglock' => true])
            ->on('PUT /domain/700000031/reglock', ['success' => true])
            ->on('GET /domain/700000031/epp', ['success' => true])
            ->on('PUT /domain/700000031/idprotection', ['success' => true])
            ->on('GET /domain/700000031', ['details' => ['id' => 700000031, 'status' => 'Active', 'expires' => '2028-01-02']]);
        self::assertSame(['ns1' => 'ns5.hitechcloud.vn', 'ns2' => 'ns6.hitechcloud.vn'], hitechcloud_GetNameservers($this->params()));
        self::assertSame(['success' => true], hitechcloud_SaveNameservers($this->params(['ns3' => 'ns7.example.net'])));
        self::assertSame(['ns5.hitechcloud.vn', 'ns6.hitechcloud.vn', 'ns7.example.net'], $this->api->bodyOf('PUT /domain/700000031/ns')['nameservers'] ?? $this->api->bodyOf('PUT /domain/700000031/ns'));
        self::assertSame('locked', hitechcloud_GetRegistrarLock($this->params()));
        self::assertSame(['success' => true], hitechcloud_SaveRegistrarLock($this->params(['lockenabled' => 'unlocked'])));
        self::assertFalse($this->api->bodyOf('PUT /domain/700000031/reglock')['switch']);
        self::assertSame([], hitechcloud_GetEPPCode($this->params()), 'code e-mailed to the registrant → empty success');
        self::assertSame(['success' => true], hitechcloud_IDProtectToggle($this->params(['protectenable' => true])));
        self::assertStringContainsString('VNNIC', hitechcloud_IDProtectToggle($this->params(['domainname' => 'example.vn', 'protectenable' => true]))['error']);
    }

    public function testSyncAndTransferSync(): void
    {
        Links::save(Links::DOMAIN, 31, 'ote', ['remote_id' => 700000031]);
        $this->api->on('GET /domain/700000031', ['details' => ['id' => 700000031, 'status' => 'Active', 'expires' => '2028-01-02']]);
        $sync = hitechcloud_Sync($this->params());
        self::assertTrue($sync['active']);
        self::assertSame('2028-01-02', $sync['expirydate']);
        self::assertTrue(hitechcloud_TransferSync($this->params())['completed']);

        $this->api->on('GET /domain/700000031', ['details' => ['id' => 700000031, 'status' => 'Pending Transfer']]);
        self::assertSame([], hitechcloud_TransferSync($this->params()));
    }

    public function testDnsDiff(): void
    {
        Links::save(Links::DOMAIN, 31, 'ote', ['remote_id' => 700000031]);
        $this->api->on('GET /domain/700000031/dns', ['records' => [
            ['id' => 0, 'name' => '@', 'type' => 'A', 'content' => '192.0.2.1'],
            ['id' => 1, 'name' => 'www', 'type' => 'CNAME', 'content' => 'example.com'],
        ]])->on('DELETE /domain/700000031/dns/1', ['success' => true])->on('POST /domain/700000031/dns', ['success' => true]);
        $records = hitechcloud_GetDNS($this->params());
        self::assertCount(2, $records);
        self::assertSame(['success' => true], hitechcloud_SaveDNS($this->params(['dnsrecords' => [
            ['hostname' => '@', 'type' => 'A', 'address' => '192.0.2.1', 'priority' => 'N/A'],
            ['hostname' => 'mail', 'type' => 'MX', 'address' => 'mx.example.com', 'priority' => '10'],
        ]])));
        self::assertContains('DELETE /domain/700000031/dns/1', $this->api->calls());
        self::assertSame('MX', $this->api->bodyOf('POST /domain/700000031/dns')['type']);
    }

    public function testCheckAvailabilityAndPricing(): void
    {
        $this->api->on('POST /domain/lookup', static function ($req): array {
            $name = json_decode((string) $req->getBody(), true)['name'];

            return ['status' => $name === 'free.com' ? 'ok' : 'registered'];
        });
        $list = hitechcloud_CheckAvailability(['APIToken' => 'hbuat_testtokentesttoken', 'Environment' => 'ote', 'searchTerm' => 'free', 'tldsToInclude' => ['.com', 'vn']]);
        self::assertCount(2, $list);
        self::assertSame('available for registration', $list[0]->status);
        self::assertSame('registered', $list[1]->status);

        $prices = hitechcloud_GetTldPricing(['APIToken' => 'hbuat_testtokentesttoken', 'Environment' => 'ote', 'Currency' => 'VND']);
        self::assertCount(2, $prices);
        self::assertSame('.com', $prices[0]->data['extension']);
        self::assertSame(300000.0, $prices[0]->data['registerPrice']);
        self::assertSame(2, $prices[0]->data['maxYears']);
    }

    public function testNotInAccount(): void
    {
        $this->api->on('GET /domain/name/example.com', ['details' => []]);
        self::assertStringContainsString('not in your HiTechCloud account', hitechcloud_GetNameservers($this->params())['error']);
    }

    public function testRegistrarLockReadsUserApiRegistrarLockKey(): void
    {
        // Real User API shape of GET /domain/@id/reglock (userapi domain_reglock).
        Links::save(Links::DOMAIN, 31, 'ote', ['remote_id' => 700000031]);
        $this->api->on('GET /domain/700000031/reglock', ['success' => true, 'registrar_lock' => '1']);
        self::assertSame('locked', hitechcloud_GetRegistrarLock($this->params()));
    }

    public function testRegistrarUnlockedReadsUserApiRegistrarLockKey(): void
    {
        Links::save(Links::DOMAIN, 31, 'ote', ['remote_id' => 700000031]);
        $this->api->on('GET /domain/700000031/reglock', ['success' => true, 'registrar_lock' => false]);
        self::assertSame('unlocked', hitechcloud_GetRegistrarLock($this->params()));
    }
}
