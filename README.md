# SalesForce Connector

The **SalesForce Connector** plugin allows you to connect your SalesForce instance to your WordPress website.

When a visitor submits the plugin's form block, the plugin looks up the SalesForce Contact or Lead with the submitted email address and records the submission date on it.

## Requirements

- WordPress 6.9 or higher
- PHP 8.2 or higher
- A SalesForce connected app (see below)

## Installation

Clone this repository or [download](https://github.com/rtahina/salesforce-connector/archive/refs/heads/master.zip) it as a ZIP file into `wp-content/plugins/`, then run `composer install --no-dev` and activate the plugin.

## SalesForce setup

### 1. Create the `Website_Contact_Form__c` field (required)

The contact form writes the submission date and time to a custom **Date/Time** field. Create it in SalesForce **before** using the form, otherwise every submission fails with an `INVALID_FIELD` error (written to the debug log when `WP_DEBUG_LOG` is enabled; visitors only see a generic error).

Create the field on **both Contact and Lead**, with the **same API name** on each:

1. In **Setup → Object Manager → Contact → Fields & Relationships**, click **New**.
2. Choose **Date/Time**, set the field label to `Website Contact Form`. SalesForce fills in the API name `Website_Contact_Form__c`.
3. In the field-level security step, make the field **visible and editable** for the profile or permission set of the SalesForce user who connects the website.
4. Repeat steps 1 to 3 on the **Lead** object.

The value is stored in UTC, e.g. `2026-12-11T14:05:00Z`. SalesForce displays it in each user's time zone.

You can use another field name: enter its API name in **Tools → SalesForce connection → Settings → Contact form field**. It must be a custom field (ending with `__c`, optionally with a managed package prefix such as `acme__Website_Contact_Form__c`) and exist on both Contact and Lead.

### 2. Create a connected app

1. In **Setup → App Manager**, create a connected app with **OAuth settings enabled**.
2. **Callback URL**: `https://your-site.com/rtsc-salesforce-callback/`.
3. **OAuth scopes**: *Manage user data via APIs (api)* and *Perform requests at any time (refresh_token, offline_access)*.
4. PKCE is always used by the plugin, so you can enable **Require Proof Key for Code Exchange (PKCE)**.

### 3. Connect the website

1. In WordPress, go to **Tools → SalesForce connection → Settings**.
2. Enter the connected app's **Consumer Key** (client ID) and **Consumer Secret**.
3. Set the **Login URL**: `https://login.salesforce.com` (production), `https://test.salesforce.com` (sandbox) or your My Domain URL, such as `https://acme.my.salesforce.com`.
4. Save, open the **Connect** tab and click **Login to SalesForce**.

Once connected, the **Connect** tab shows the SalesForce instance URL and when the current token was issued. Tokens are never displayed.

### Disconnect

Click **Revoke connection** in the **Connect** tab. The plugin revokes its token on SalesForce, then forgets it. If SalesForce cannot be reached, the website stays connected and an error is shown: try again later.

Only administrators (users with the `manage_options` capability) can see the settings page, connect or disconnect the website.

## Privacy

The form gives visitors the same reply whether or not their email address is found in SalesForce, so it cannot be used to find out who is in your CRM. Email addresses that match no Contact or Lead are not stored or logged.

## Development

| Command | Purpose |
| --- | --- |
| `composer test:unit` | Unit tests (no WordPress) |
| `composer test:integration` | Integration tests (needs the `wordpress_test` database) |
| `.\vendor\bin\phpcs` | Coding standards |
| `.\vendor\bin\phpstan analyse` | Static analysis |
| `npm run build:blocks` | Build the blocks |

SalesForce is never called in tests: its responses are faked.

## Changelog

See [README.txt](README.txt).
