<?php

declare(strict_types=1);

namespace HiTechCloud\Reseller\Whmcs;

use HiTechCloud\Reseller\ApiClient;
use HiTechCloud\Reseller\ApiError;
use HiTechCloud\Reseller\Credentials;
use HiTechCloud\Reseller\DomainRegistrar;
use HiTechCloud\Reseller\Environment;
use HiTechCloud\Reseller\Lifecycle;
use HiTechCloud\Reseller\OrderResult;
use HiTechCloud\Reseller\StatusMap;

/**
 * WHMCS registrar module "hitechcloud" on the User API. Registration, transfer and renewal
 * place upstream orders and (optionally) pay them from the reseller credit; a second call for
 * the same WHMCS domain never places a second order — it only retries the payment.
 *
 * Not offered by the User API to a customer account, so not implemented (WHMCS hides the
 * feature when the function is missing): domain deletion/release, private nameserver (glue)
 * management, contact editing through WHMCS (the contact format is not documented).
 */
final class RegistrarModule
{
    public const MODULE = 'hitechcloud';

    /** @param array<string, mixed> $params */
    public static function client(array $params): ApiClient
    {
        $token = trim((string) ($params['APIToken'] ?? ''));
        if ($token === '') {
            return ClientFactory::fromSettings(self::MODULE);
        }

        return ClientFactory::fromCredentials(new Credentials(Environment::fromString((string) ($params['Environment'] ?? 'ote')), $token), self::MODULE);
    }

    /** @return array<string, array<string, mixed>> */
    public static function config(): array
    {
        return [
            'FriendlyName' => ['Type' => 'System', 'Value' => 'HiTechCloud'],
            'Description' => ['Type' => 'System', 'Value' => 'Register, transfer and manage domains through the HiTechCloud User API. Leave the token empty to use the one stored in Addons → HiTechCloud Reseller.'],
            'APIToken' => ['FriendlyName' => 'API token', 'Type' => 'password', 'Size' => '60', 'Description' => 'Personal access token hbuat_… (stored encrypted by WHMCS)'],
            'Environment' => ['FriendlyName' => 'Environment', 'Type' => 'dropdown', 'Options' => 'ote,production', 'Default' => 'ote', 'Description' => 'ote = sandbox (writes simulated); production = real registrations'],
            'AutoPay' => ['FriendlyName' => 'Auto-pay', 'Type' => 'yesno', 'Default' => 'on', 'Description' => 'Pay upstream domain invoices from your HiTechCloud credit'],
            'CreateContacts' => ['FriendlyName' => 'Registrant contacts', 'Type' => 'yesno', 'Default' => 'on', 'Description' => 'Create an upstream contact from the WHMCS registrant (required for .vn); off = use your account profile'],
            'Currency' => ['FriendlyName' => 'Price currency', 'Type' => 'text', 'Size' => '5', 'Default' => 'VND', 'Description' => 'Currency of your HiTechCloud account, used by the TLD price sync'],
        ];
    }

    /** @param array<string, mixed> $params */
    public static function domainName(array $params): string
    {
        $name = (string) ($params['domainname'] ?? '');
        if ($name === '') {
            $name = trim((string) ($params['sld'] ?? '')) . '.' . ltrim((string) ($params['tld'] ?? ''), '.');
        }

        return DomainRegistrar::normalize($name);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function register(array $params, bool $transfer = false): array
    {
        $domainId = (int) ($params['domainid'] ?? 0);
        $name = self::domainName($params);
        try {
            $api = self::client($params);
            $env = $api->environment()->name();
            $link = Links::find(Links::DOMAIN, $domainId, $env);
            if ($link !== null && !empty($link['remote_id'])) {
                return self::settle($api, $params, $link, $domainId);
            }
            $registrar = new DomainRegistrar($api);
            if (!$transfer && $registrar->isAvailable($name) === false) {
                return ['error' => 'Domain ' . $name . ' is not available for registration'];
            }
            $contacts = self::contacts($api, $params);
            $years = max(1, (int) ($params['regperiod'] ?? 1));
            $ns = self::nameservers($params);
            $result = $transfer
                ? $registrar->transfer($name, $years, (string) ($params['eppcode'] ?? $params['transfersecret'] ?? ''), $ns, $contacts)
                : $registrar->register($name, $years, $ns, $contacts);
            $remoteId = $result->itemId ?? $registrar->findId($name);
            Links::save(Links::DOMAIN, $domainId, $env, [
                'remote_id' => $remoteId,
                'order_num' => $result->orderNumber,
                'invoice_id' => $result->invoiceId,
                'paid' => 0,
                'remote_status' => $transfer ? StatusMap::DOMAIN_PENDING_TRANSFER : StatusMap::DOMAIN_PENDING_REGISTRATION,
            ]);
            Links::appendNote(Links::DOMAIN, $domainId, $env, ($transfer ? 'transfer' : 'registration') . ' order #' . ($result->orderNumber ?? '?') . ' placed, upstream domain #' . ($remoteId ?? '?'));
            if (!empty($params['idprotection']) && $remoteId !== null && !str_ends_with($name, '.vn')) {
                try {
                    $registrar->setIdProtection($remoteId, true);
                } catch (ApiError $e) {
                    Links::appendNote(Links::DOMAIN, $domainId, $env, 'ID protection not enabled: ' . $e->getMessage());
                }
            }

            return self::settle($api, $params, Links::find(Links::DOMAIN, $domainId, $env) ?? [], $domainId);
        } catch (ApiError $e) {
            return ['error' => $e->summary()];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function renew(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $result = $r->renew($id, max(1, (int) ($params['regperiod'] ?? 1)));
            $domainId = (int) ($params['domainid'] ?? 0);
            $env = $api->environment()->name();
            Links::save(Links::DOMAIN, $domainId, $env, ['remote_id' => $id, 'invoice_id' => $result->invoiceId, 'paid' => 0]);

            return self::pay($api, $params, $result, $domainId);
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function getNameservers(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id): array {
            $out = [];
            foreach (array_slice($r->nameservers($id), 0, 5) as $i => $ns) {
                $out['ns' . ($i + 1)] = $ns;
            }

            return $out;
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function saveNameservers(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $r->setNameservers($id, self::nameservers($params));

            return ['success' => true];
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return string|array<string, mixed>
     */
    public static function getLock(array $params)
    {
        $res = self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id): array {
            $locked = $r->isLocked($id);

            return ['lock' => $locked === null ? '' : ($locked ? 'locked' : 'unlocked')];
        });

        return isset($res['lock']) ? (string) $res['lock'] : $res;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function saveLock(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $r->setLock($id, ($params['lockenabled'] ?? '') === 'locked');

            return ['success' => true];
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function eppCode(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id): array {
            $code = $r->eppCode($id);

            // An empty success tells WHMCS the code was e-mailed to the registrant.
            return $code !== null ? ['eppcode' => $code] : [];
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function idProtect(array $params): array
    {
        if (!empty($params['protectenable']) && str_ends_with(self::domainName($params), '.vn')) {
            return ['error' => 'VNNIC does not allow hiding the registrant of .vn domains'];
        }

        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $r->setIdProtection($id, !empty($params['protectenable']));

            return ['success' => true];
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<int|string, mixed>
     */
    public static function getDns(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id): array {
            $out = [];
            foreach ($r->dnsRecords($id) as $rec) {
                $out[] = ['hostname' => $rec['name'], 'type' => $rec['type'], 'address' => $rec['content'], 'priority' => $rec['priority'] > 0 ? (string) $rec['priority'] : 'N/A', 'recid' => (string) $rec['index']];
            }

            return $out;
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function saveDns(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $wanted = [];
            foreach ((array) ($params['dnsrecords'] ?? []) as $rec) {
                if (!is_array($rec) || trim((string) ($rec['address'] ?? '')) === '') {
                    continue;
                }
                $wanted[] = [
                    'name' => trim((string) ($rec['hostname'] ?? '')),
                    'type' => strtoupper(trim((string) ($rec['type'] ?? ''))),
                    'content' => trim((string) $rec['address']),
                    'priority' => is_numeric($rec['priority'] ?? null) ? (int) $rec['priority'] : 0,
                ];
            }
            $r->saveDns($id, $wanted);

            return ['success' => true];
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function sync(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id) use ($params): array {
            $d = $r->details($id);
            $flags = StatusMap::domainFlags((string) ($d['status'] ?? ''));
            $out = ['active' => $flags['active'], 'expired' => $flags['expired'], 'transferredAway' => $flags['transferredAway']];
            if (!empty($d['expires']) && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $d['expires']) && !str_starts_with((string) $d['expires'], '0000')) {
                $out['expirydate'] = substr((string) $d['expires'], 0, 10);
            }
            Links::save(Links::DOMAIN, (int) ($params['domainid'] ?? 0), $api->environment()->name(), ['remote_id' => $id, 'remote_status' => (string) ($d['status'] ?? ''), 'remote_next_due' => $out['expirydate'] ?? null, 'last_sync' => Db::now()]);

            return $out;
        });
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function transferSync(array $params): array
    {
        return self::withDomain($params, static function (ApiClient $api, DomainRegistrar $r, int $id): array {
            $d = $r->details($id);
            $status = StatusMap::domain((string) ($d['status'] ?? ''));
            if ($status === StatusMap::DOMAIN_ACTIVE) {
                $out = ['completed' => true];
                if (!empty($d['expires']) && !str_starts_with((string) $d['expires'], '0000')) {
                    $out['expirydate'] = substr((string) $d['expires'], 0, 10);
                }

                return $out;
            }
            if (in_array($status, [StatusMap::DOMAIN_CANCELLED, StatusMap::DOMAIN_FRAUD], true)) {
                return ['failed' => true, 'reason' => 'Upstream transfer status: ' . (string) ($d['status'] ?? '')];
            }

            return [];
        }, true);
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array{sld: string, tld: string, available: ?bool}>
     */
    public static function checkAvailability(array $params): array
    {
        $api = self::client($params);
        $r = new DomainRegistrar($api);
        $sld = strtolower(trim((string) ($params['isIdnDomain'] ?? false ? ($params['punyCodeSearchTerm'] ?? $params['searchTerm'] ?? '') : ($params['searchTerm'] ?? ''))));
        $out = [];
        foreach ((array) ($params['tldsToInclude'] ?? []) as $tld) {
            $tld = '.' . ltrim(strtolower((string) $tld), '.');
            $out[] = ['sld' => $sld, 'tld' => $tld, 'available' => $r->isAvailable($sld . $tld)];
        }

        return $out;
    }

    /**
     * TLD prices for WHMCS "Registrar TLD Sync" (the margin is set in that WHMCS screen).
     *
     * @param array<string, mixed> $params
     * @return list<array{tld: string, min: int, max: int, register: float, renew: float, transfer: float, redemption: float, currency: string}>
     */
    public static function tldPricing(array $params): array
    {
        $out = [];
        foreach ((new \HiTechCloud\Reseller\Catalog(self::client($params)))->tlds() as $tld => $row) {
            if ($row['periods'] === []) {
                continue;
            }
            $years = array_keys($row['periods']);
            $first = $row['periods'][min($years)];
            $out[] = [
                'tld' => $tld,
                'min' => min($years),
                'max' => max($years),
                'register' => $first['register'],
                'renew' => $first['renew'] > 0 ? $first['renew'] : $first['register'],
                'transfer' => $first['transfer'],
                'redemption' => $first['redemption'],
                'currency' => strtoupper((string) ($params['Currency'] ?? 'VND')) ?: 'VND',
            ];
        }

        return $out;
    }

    /**
     * Upstream contact IDs for registrant/admin/tech/billing, reusing one per identical contact.
     *
     * @param array<string, mixed> $params
     * @return array{registrant?: int, admin?: int, tech?: int, billing?: int}
     */
    private static function contacts(ApiClient $api, array $params): array
    {
        if (isset($params['CreateContacts']) && !self::on($params['CreateContacts'])) {
            return [];
        }
        $extra = array_change_key_case((array) ($params['additionalfields'] ?? []), CASE_LOWER);
        $contact = [
            'type' => trim((string) ($params['companyname'] ?? '')) !== '' ? 'Company' : 'Private',
            'firstname' => (string) ($params['firstname'] ?? ''),
            'lastname' => (string) ($params['lastname'] ?? ''),
            'companyname' => (string) ($params['companyname'] ?? ''),
            'email' => (string) ($params['email'] ?? ''),
            'address1' => (string) ($params['address1'] ?? ''),
            'address2' => (string) ($params['address2'] ?? ''),
            'city' => (string) ($params['city'] ?? ''),
            'state' => (string) ($params['fullstate'] ?? $params['state'] ?? ''),
            'postcode' => (string) ($params['postcode'] ?? ''),
            'country' => (string) ($params['countrycode'] ?? $params['country'] ?? ''),
            'phonenumber' => (string) ($params['phonenumberformatted'] ?? $params['fullphonenumber'] ?? $params['phonenumber'] ?? ''),
            'nationalid' => (string) ($extra['id number'] ?? $extra['nationalid'] ?? $extra['cccd'] ?? ''),
            'birthday' => (string) ($extra['birthday'] ?? $extra['date of birth'] ?? ''),
            'gender' => (string) ($extra['gender'] ?? ''),
            'taxid' => (string) ($extra['tax id'] ?? $extra['taxid'] ?? $params['tax_id'] ?? ''),
        ];
        if ($contact['email'] === '' || $contact['lastname'] === '') {
            throw ApiError::config('registrant e-mail and last name are required');
        }
        $ref = substr(sha1((string) json_encode($contact)), 0, 40);
        $userId = (int) ($params['userid'] ?? 0);
        $env = $api->environment()->name();
        $link = Links::find(Links::CONTACT, $userId, $env, $ref);
        $id = (int) ($link['remote_id'] ?? 0);
        if ($id <= 0) {
            $id = (new DomainRegistrar($api))->createContact($contact);
            Links::save(Links::CONTACT, $userId, $env, ['remote_id' => $id], $ref);
        }

        return ['registrant' => $id, 'admin' => $id, 'tech' => $id, 'billing' => $id];
    }

    /**
     * @param array<string, mixed> $params
     * @return list<string>
     */
    private static function nameservers(array $params): array
    {
        $out = [];
        for ($i = 1; $i <= 5; $i++) {
            $ns = strtolower(trim((string) ($params['ns' . $i] ?? '')));
            if ($ns !== '') {
                $out[] = $ns;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $link
     * @return array<string, mixed>
     */
    private static function settle(ApiClient $api, array $params, array $link, int $domainId): array
    {
        $invoice = (int) ($link['invoice_id'] ?? 0);
        if (!empty($link['paid']) || $invoice <= 0) {
            return ['success' => true];
        }
        if (isset($params['AutoPay']) && !self::on($params['AutoPay'])) {
            return ['success' => true];
        }
        $env = $api->environment()->name();
        $reason = (new Lifecycle($api))->payFromCredit($invoice);
        if ($reason !== null) {
            Links::appendNote(Links::DOMAIN, $domainId, $env, 'upstream invoice #' . $invoice . ' NOT paid: ' . $reason);

            return ['error' => 'HiTechCloud: order placed but upstream invoice #' . $invoice . ' is not paid: ' . $reason . '. Add funds, then retry — only the payment is retried.'];
        }
        Links::save(Links::DOMAIN, $domainId, $env, ['paid' => 1]);
        Links::appendNote(Links::DOMAIN, $domainId, $env, 'upstream invoice #' . $invoice . ' paid from credit');

        return ['success' => true];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function pay(ApiClient $api, array $params, OrderResult $result, int $domainId): array
    {
        return self::settle($api, $params, ['invoice_id' => $result->invoiceId, 'paid' => 0], $domainId);
    }

    /**
     * @param array<string, mixed> $params
     * @param callable(ApiClient, DomainRegistrar, int): array<int|string, mixed> $fn
     * @return array<int|string, mixed>
     */
    private static function withDomain(array $params, callable $fn, bool $pendingIsOk = false): array
    {
        try {
            $api = self::client($params);
            $registrar = new DomainRegistrar($api);
            $link = Links::find(Links::DOMAIN, (int) ($params['domainid'] ?? 0), $api->environment()->name());
            $id = (int) ($link['remote_id'] ?? 0);
            if ($id <= 0) {
                $id = (int) ($registrar->findId(self::domainName($params)) ?? 0);
            }
            if ($id <= 0) {
                return $pendingIsOk ? [] : ['error' => 'Domain ' . self::domainName($params) . ' is not in your HiTechCloud account (' . $api->environment()->label() . ')'];
            }

            return $fn($api, $registrar, $id);
        } catch (ApiError $e) {
            return ['error' => $e->summary()];
        }
    }

    /** @param mixed $v */
    private static function on($v): bool
    {
        return in_array(strtolower((string) $v), ['on', '1', 'yes', 'true'], true);
    }
}
