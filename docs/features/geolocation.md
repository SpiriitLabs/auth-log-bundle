---
description: "Enrich each log with city, country and coordinates — a local MaxMind GeoIP2 database in production, the IP API service in development only."
---

# Geolocation

Geolocation enriches each log with a city, country, latitude and longitude. Three providers are available — **GeoIP2 is the one to use in production**, InternetData is an HTTPS API when you would rather not maintain a database, and IP API is a development convenience.

| Provider | Outbound call | Production |
|---|---|---|
| `geoip2` | none — local database lookup | ✅ recommended |
| `internetData` | HTTPS call to a third party | ✅ once the transfer is declared |
| `ipApi` | unencrypted HTTP call to a third party | ❌ development only |

## GeoIP2 (local database) — recommended

Resolves the IP against a local MaxMind database: no external call, no rate limit, and no user data leaving your infrastructure.

```bash
composer require geoip2/geoip2
```

```yaml
spiriit_auth_log:
    location:
        provider: 'geoip2'
        geoip2_database_path: '%kernel.project_dir%/var/GeoLite2-City.mmdb'
```

You must download the `GeoLite2-City.mmdb` database yourself and keep it up to date.

## InternetData (external service)

Calls the [InternetData](https://internetdata.io/?utm_source=github&utm_medium=referral&utm_campaign=integration-auth-log-bundle) API over HTTPS, with no database to maintain.

```yaml
spiriit_auth_log:
    location:
        provider: 'internetData'
        internetdata_api_key: '%env(INTERNETDATA_API_KEY)%' # optional
```

The log gets the country. The city and the coordinates are only filled with the API key of a paid plan, and stay `null` otherwise.

The request has the same time limits as IP API's below, and any failure drops the location and lets the login proceed. The IP address of every authenticated user goes to a third party here too, so declare the transfer in your record of processing activities: [terms](https://internetdata.io/terms?utm_source=github&utm_medium=referral&utm_campaign=integration-auth-log-bundle), [privacy policy](https://internetdata.io/privacy?utm_source=github&utm_medium=referral&utm_campaign=integration-auth-log-bundle).

## IP API (external service) — development only

Calls the [ip-api.com](https://ip-api.com) service. No database to maintain, but the free tier is limited to **45 requests per minute**.

The request is bounded (2 s idle, 4 s total). If ip-api.com is slow or unreachable, the location is dropped, a warning is logged and the login proceeds normally — the log is recorded without location. On the synchronous path an outage still adds up to 4 s to every login, so move the call out of the request with [async processing](/features/messenger).
::: danger The user's IP address leaves your server in clear text
The free tier of ip-api.com exposes no HTTPS endpoint — only the paid `pro.ip-api.com` does — so the bundle queries it over plain `http://`. Two consequences:

- **The IP address of every authenticated user** — personal data under the GDPR — is sent unencrypted to a third party you have no contract with. Using this provider in production makes that transfer a processing activity to declare in your record of processing activities (GDPR art. 30), and to cover with the third party's terms.
- **The response is trusted as-is.** Anyone able to observe or tamper with the traffic between your server and ip-api.com can rewrite the location before it reaches the alert email and the persisted log — showing "Paris, France" for a login from Moscow. The user then acknowledges a fraudulent login, and the very signal the detection relies on is turned against them.

Keep `ipApi` for development, and use `geoip2` — or no provider at all — in production.
:::

```yaml
spiriit_auth_log:
    location:
        provider: 'ipApi'
```

::: warning Rate limit
Because the call happens during login, a burst of logins can hit the limit. Combine this provider with [async processing](/features/messenger) on a busy application.
:::

## Disabling geolocation

Set the provider to `null` — logs are then recorded with the IP address and user agent only. Nothing leaves your server, and the IP/user-agent pair is still enough to detect a new context.

```yaml
spiriit_auth_log:
    location:
        provider: null
```
