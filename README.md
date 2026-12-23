# [<img src="https://s3.internetdata.io/internetdata-public/brand/mark.svg" alt="InternetData" height="28"/>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin) InternetData Order Check for Magento and Adobe Commerce

[![Packagist](https://img.shields.io/packagist/v/internetdata/module-order-check)](https://packagist.org/packages/internetdata/module-order-check)
[![license](https://img.shields.io/github/license/internetdata/magento-plugin)](LICENSE)

A [Magento Open Source](https://github.com/magento/magento2) and Adobe Commerce module that looks up the address each order is placed from with the [InternetData](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin) API. It refuses an order, puts it on hold or writes a note on it when it comes through a VPN, a proxy or Tor, from a country you choose, or from another country than the one it's billed to.

## Getting Started

It takes Magento 2.4.7 or later, on PHP 8.2 or later.

```bash
composer require internetdata/module-order-check
bin/magento module:enable InternetData_OrderCheck
bin/magento setup:upgrade
```

In production mode, run `bin/magento setup:di:compile` after that.

1. Create a key at [app.internetdata.io/api/keys](https://app.internetdata.io/api/keys?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin). A free key, with no card, answers the country, the network, Tor and privacy relays. The other rules take [a paid plan](https://internetdata.io/pricing?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin), at the volume you need.
2. In the admin, open **Stores** > **Configuration** > **Sales** > **InternetData Order Check**, and paste the key into **API Key**.
3. Set **What to Do with an Order That Matches** to **Write a Note on It**. The notes on your next orders show what the rules would have caught. Then choose to hold those orders or to refuse them.

To keep the key out of the database, set it with `bin/magento config:set --lock-env internetdata_order_check/general/api_key <key>`, which writes it to `app/etc/env.php` and locks it in the admin.

## Settings

| Setting | An order matches when |
|---|---|
| Placed Through | It comes through any of these you choose: a VPN, Tor, a public, residential, mobile, datacenter or ISP proxy, a hosting or cloud server, a privacy relay. |
| From Another Country Than It's Billed To | The billing address is in another country. People also travel, so holding suits this one better than refusing. |
| By Country, Countries | It comes from one of the countries you list, or from any other than those. |
| Never Match | Never, for the addresses, ranges and AS numbers listed here, such as `203.0.113.7`, `2001:db8::/32` or `AS15169`. |
| Match When a Check Fails | The API can't be reached or your quota is used up. Off, such an order goes through. |
| Message for a Refused Order | What the buyer reads in place of the module's own message. |

Each can differ by website and store view. **Trusted Proxies** is for the whole installation: see below.

## How it works

- **When.** At the last step before an order exists, in the storefront, over REST and over GraphQL, so every checkout goes through it. Orders made in the admin or by an integration aren't checked, since no buyer's address comes with them. Neither are orders made by Adobe Commerce's asynchronous order placement, which is off unless you turned it on.
- **On hold.** The order is held as it is placed, or once it's paid where the payment comes later. Release it with **Unhold**, and it stays released.
- **The note.** It's in the order's comments, where only you see it: `InternetData: placed through a VPN (mullvad), from NL, 31173 Services AB, 185.65.134.1.`
- **Privacy relays.** A relay, such as iCloud Private Relay, is judged as a relay alone, though it runs on a hosting network.
- **What your plan leaves out.** A rule on something your key isn't answered matches no order, and `var/log/system.log` says so.
- **Failures.** A lookup gets three seconds and one more try. `var/log/system.log` has each one that failed.

### Behind a proxy or a CDN

Behind Cloudflare, Fastly (which is in front of Adobe Commerce on cloud infrastructure) or a proxy with a private address, the module reads the buyer's address from `X-Forwarded-For`. For any other, add its addresses under **Trusted Proxies**. Otherwise every order seems to come from the proxy.

## What it sends

For each order, the buyer's IP address, with your key, to `https://api.internetdata.io`, naming `internetdata-magento/<version>` in the User-Agent. Nothing about the buyer or the order leaves your store. Our privacy policy is at [internetdata.io/privacy](https://internetdata.io/privacy?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin), and questions go to support@internetdata.io.

## Development

`bash scripts/e2e.sh` installs the module in two releases of Magento Open Source in Docker, runs its unit tests and Adobe's coding standard there, and places orders by REST and GraphQL. It takes about ten minutes the first time. `python3 scripts/update-ranges.py` refreshes the addresses of Cloudflare and Fastly.

## Other Libraries

There are official InternetData client libraries available for many languages including PHP, Python, Go, Java, and Ruby. See our GitHub at https://github.com/internetdata for more.

## About InternetData

Geolocation, anonymity, ownership, network, service and domain data for any IP address, AS or domain, by API or as databases you download.

[<picture><source media="(prefers-color-scheme: dark)" srcset="https://s3.internetdata.io/internetdata-public/brand/logo-dark.svg"><img src="https://s3.internetdata.io/internetdata-public/brand/logo.svg" alt="InternetData" height="40"/></picture>](https://internetdata.io/?utm_source=readme&utm_medium=referral&utm_campaign=magento-plugin)

## License

This project is licensed under the [MIT License](LICENSE).
