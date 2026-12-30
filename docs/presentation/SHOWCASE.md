<p align="center"><img src="images/banner-en.png" alt="HiTechCloud Domain Registrar for WHMCS"></p>

# HiTechCloud Domain Registrar for WHMCS: showcase

**English** · [Tiếng Việt](SHOWCASE.vi.md) · [Back to README](../../README.md)

Register, transfer and renew .vn and international domains from WHMCS.

Download: [PowerPoint](hitechcloud-whmcs-domains-en.pptx) · [PDF](hitechcloud-whmcs-domains-en.pdf)

## Domains and hosting on one WHMCS invoice

| Before | With this project |
| --- | --- |
| Paid domains are registered by hand at the supplier | RegisterDomain checks, orders and pays the domain |
| A failed payment can turn into a second registration order | A retry pays the same invoice and never orders twice |
| Cost prices of each TLD are typed into WHMCS | GetTldPricing feeds the WHMCS TLD import; you add the margin |

## What the registrar module does

<img src="images/features-en.png" alt="Register and transfer; Renewal and sync; Nameservers and DNS; Lock and EPP code; ID protection; TLD price import">

## How a .vn or .com order is processed

<img src="images/flow-en.png" alt="Name checked → Contact created → Domain ordered → Paid from credit">

## Files in modules/registrars/hitechcloud

| Part | What it does |
| --- | --- |
| hitechcloud.php | The registrar functions WHMCS calls |
| lib/RegistrarModule.php | Settings, contact mapping, orders, DNS difference and sync |
| whmcs.json | Module description for WHMCS |
| hitechcloud-whmcs-core | Required addon: token, HTTP client on the PHP SDK, log |

## Install on WHMCS

1. Install and configure hitechcloud-whmcs-core
2. Unzip this module into the WHMCS root
3. Activate HiTechCloud in Domain Registrars, choose ote to test
4. Import TLDs and set your selling prices

```bash
unzip hitechcloud-whmcs-domains-<version>.zip \
  -d /path/to/whmcs

# System Settings > Domain Registrars
#   HiTechCloud > Activate, environment: ote
# System Settings > Domain Pricing
#   import TLDs from HiTechCloud
```

## What the User API does not offer

- **No domain deletion.** WHMCS shows the action as unsupported; the domain can only expire
- **No glue records.** Private nameservers are not implemented
- **Contacts fixed after registration.** Contact editing is not available through this module
- **Core 0.1.1 or newer.** Earlier core versions return a wrong registrar lock state

## Deck preview

[<img src="images/deck-en.png" alt="Deck preview">](hitechcloud-whmcs-domains-en.pdf)
