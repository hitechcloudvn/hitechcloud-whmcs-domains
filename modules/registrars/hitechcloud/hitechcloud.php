<?php

/**
 * HiTechCloud — WHMCS registrar module. Requires the core addon (hitechcloud-whmcs-core).
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use HiTechCloud\Reseller\Whmcs\RegistrarModule;

function hitechcloud_registrar_core(): bool
{
    static $ok = null;
    if ($ok === null) {
        $bootstrap = (defined('ROOTDIR') ? ROOTDIR : dirname(__DIR__, 3)) . '/modules/addons/hitechcloud/bootstrap.php';
        $ok = is_file($bootstrap);
        if ($ok) {
            require_once $bootstrap;
            require_once __DIR__ . '/lib/RegistrarModule.php';
        }
    }

    return $ok;
}

/**
 * @return array<string, mixed>
 */
function hitechcloud_registrar_missing(): array
{
    return ['error' => 'HiTechCloud core addon is not installed: install hitechcloud-whmcs-core into modules/addons/hitechcloud first.'];
}

/**
 * @return array<string, mixed>
 */
function hitechcloud_MetaData(): array
{
    return ['DisplayName' => 'HiTechCloud', 'APIVersion' => '1.1'];
}

/**
 * @return array<string, mixed>
 */
function hitechcloud_getConfigArray(): array
{
    if (!hitechcloud_registrar_core()) {
        return ['FriendlyName' => ['Type' => 'System', 'Value' => 'HiTechCloud (core addon missing)']];
    }

    return RegistrarModule::config();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_RegisterDomain(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::register($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_TransferDomain(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::register($params, true) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_RenewDomain(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::renew($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_GetNameservers(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::getNameservers($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_SaveNameservers(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::saveNameservers($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return string|array<string, mixed>
 */
function hitechcloud_GetRegistrarLock(array $params)
{
    return hitechcloud_registrar_core() ? RegistrarModule::getLock($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_SaveRegistrarLock(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::saveLock($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_GetEPPCode(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::eppCode($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_IDProtectToggle(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::idProtect($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<int|string, mixed>
 */
function hitechcloud_GetDNS(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::getDns($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_SaveDNS(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::saveDns($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_Sync(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::sync($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function hitechcloud_TransferSync(array $params): array
{
    return hitechcloud_registrar_core() ? RegistrarModule::transferSync($params) : hitechcloud_registrar_missing();
}

/**
 * @param array<string, mixed> $params
 * @return \WHMCS\Domains\DomainLookup\ResultsList
 */
function hitechcloud_CheckAvailability(array $params)
{
    if (!hitechcloud_registrar_core()) {
        throw new \RuntimeException(hitechcloud_registrar_missing()['error']);
    }
    $results = new \WHMCS\Domains\DomainLookup\ResultsList();
    foreach (RegistrarModule::checkAvailability($params) as $row) {
        $result = new \WHMCS\Domains\DomainLookup\SearchResult($row['sld'], $row['tld']);
        if ($row['available'] === true) {
            $result->setStatus(\WHMCS\Domains\DomainLookup\SearchResult::STATUS_NOT_REGISTERED);
        } elseif ($row['available'] === false) {
            $result->setStatus(\WHMCS\Domains\DomainLookup\SearchResult::STATUS_REGISTERED);
        } else {
            $result->setStatus(\WHMCS\Domains\DomainLookup\SearchResult::STATUS_UNKNOWN);
        }
        $results->append($result);
    }

    return $results;
}

/**
 * @param array<string, mixed> $params
 * @return \WHMCS\Results\ResultsList
 */
function hitechcloud_GetTldPricing(array $params)
{
    if (!hitechcloud_registrar_core()) {
        throw new \RuntimeException(hitechcloud_registrar_missing()['error']);
    }
    $results = new \WHMCS\Results\ResultsList();
    foreach (RegistrarModule::tldPricing($params) as $row) {
        $item = (new \WHMCS\Domain\TopLevel\ImportItem())
            ->setExtension($row['tld'])
            ->setMinYears($row['min'])
            ->setMaxYears($row['max'])
            ->setRegisterPrice($row['register'])
            ->setRenewPrice($row['renew'])
            ->setTransferPrice($row['transfer'])
            ->setRedemptionFeePrice($row['redemption'])
            ->setCurrency($row['currency'])
            ->setEppRequired(true);
        $results[] = $item;
    }

    return $results;
}
