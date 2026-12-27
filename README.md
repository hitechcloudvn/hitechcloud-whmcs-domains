# HiTechCloud domains for WHMCS

[Tiếng Việt](README.vi.md)

WHMCS registrar module `hitechcloud`: register, transfer and manage domains through the public
User API of my.hitechcloud.vn. Needs the core addon
[hitechcloud-whmcs-core](https://github.com/hitechcloudvn/hitechcloud-whmcs-core).

## Function mapping

| WHMCS function | Upstream |
|---|---|
| RegisterDomain | Availability check, registrant contact (`POST /contact`, with the Vietnamese fields needed for .vn), `POST /domain/order` with the TLD ID from `GET /domain/order`, invoice paid from credit. A retry never orders twice |
| TransferDomain | Same with `action=transfer` and the EPP code |
| RenewDomain | `POST /domain/{id}/renew`, paid from credit |
| GetNameservers / SaveNameservers | `GET` / `PUT /domain/{id}/ns` |
| GetRegistrarLock / SaveRegistrarLock | `GET` / `PUT /domain/{id}/reglock` |
| GetEPPCode | `GET /domain/{id}/epp` (code shown, or sent to the registrant e-mail) |
| IDProtectToggle | `PUT /domain/{id}/idprotection`; refused for .vn (not allowed by the registry) |
| GetDNS / SaveDNS | `/domain/{id}/dns`: records added / removed by difference |
| Sync / TransferSync | Status and expiry date from `GET /domain/{id}` |
| CheckAvailability | `POST /domain/lookup` per TLD; unknown answers are reported as unknown, not as available |
| GetTldPricing | TLD cost prices for the WHMCS registrar TLD import (apply your margin in WHMCS) |

Not offered by the User API, so not implemented (WHMCS shows the action as unsupported): domain
deletion, private nameservers (glue records), contact editing after registration.

## Installation

1. Install and configure [hitechcloud-whmcs-core](https://github.com/hitechcloudvn/hitechcloud-whmcs-core).
2. Unzip `hitechcloud-whmcs-domains-<version>.zip` into the WHMCS root (`modules/registrars/hitechcloud`).
3. System Settings → Domain Registrars → **HiTechCloud** → Activate. Leave the token empty to use
   the addon's token; choose `ote` to test.
4. System Settings → Domain Pricing → Sync / import TLDs from HiTechCloud and set your prices.

## License

MIT, see [LICENSE](LICENSE).
