=== SalesForce Connector ===
Contributors: r1lita
Tags: connector, salesforce, CRM
Requires at least: 6.9
Tested up to: 6.9.4
Stable tag: 0.3.2
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The SalesForce Connector plugin allows you to connect your SalesForce instance to your WordPress website.

== Description ==

The SalesForce Connector plugin allows you to connect your SalesForce instance to your WordPress website.

When a visitor submits the plugin's form block, the plugin looks up the SalesForce Contact or Lead with the submitted email address and records the submission date and time on it, in the Website_Contact_Form__c custom field.

== Installation ==

1. Clone this repository or [download](https://github.com/rtahina/salesforce-connector/archive/refs/heads/master.zip) it as a ZIP file into wp-content/plugins/, run `composer install --no-dev`, then activate the plugin.
2. In SalesForce, create the Website_Contact_Form__c field on Contact and Lead (see "Which SalesForce field does the form update?" below).
3. In SalesForce, create a connected app with the callback URL https://your-site.com/rtsc-salesforce-callback/ and the "api" and "refresh_token, offline_access" OAuth scopes.
4. In WordPress, go to Tools > SalesForce connection > Settings, enter the Consumer Key, the Consumer Secret and the login URL (https://login.salesforce.com, https://test.salesforce.com for a sandbox, or your My Domain URL), then click "Login to SalesForce" in the Connect tab.

== Frequently Asked Questions ==

= Which SalesForce field does the form update? =

A custom Date/Time field named Website_Contact_Form__c, set to the submission date and time in UTC (for example 2026-12-11T14:05:00Z). The field must be created in SalesForce before the form is used, otherwise every submission fails with an INVALID_FIELD error:

* Create the field on both the Contact and the Lead objects, with the same API name: Setup > Object Manager > Contact (then Lead) > Fields & Relationships > New > Date/Time, label "Website Contact Form".
* Make the field visible and editable for the SalesForce user who connects the website (field-level security).

To use another field, enter its API name in Tools > SalesForce connection > Settings > Contact form field. It must be a custom field ending with __c that exists on both Contact and Lead.

= Does the form reveal whether an email address is in SalesForce? =

No. Visitors get the same reply whether or not their email address matches a Contact or Lead, and unmatched email addresses are neither stored nor logged.

= How do I disconnect the website from SalesForce? =

Go to Tools > SalesForce connection and click "Revoke connection" in the Connect tab. The plugin revokes its token on SalesForce, then forgets it. If SalesForce cannot be reached, the website stays connected and an error is shown. Only administrators can connect or disconnect the website.

= What happens to my data when I delete the plugin? =

Deleting the plugin from the Plugins screen removes everything it stored in the WordPress database: the SalesForce token, the settings (client ID, client secret, login URL, contact form field) and its temporary data (admin notices and unfinished logins). On a multisite network, this is done on every site. Pages and posts containing the form blocks are kept.

Deleting the plugin does not revoke its token on SalesForce. To do so, click "Revoke connection" in Tools > SalesForce connection before deleting the plugin. Deactivating the plugin keeps all its data.

= Requirements =

* PHP 8.2 or higher
* WordPress 6.9 or higher

== Changelog ==

= 0.3.2 =
* Added: deleting the plugin removes its token, settings and temporary data from the database, on every site of a multisite network.

= 0.3.1 =
* Fixed: the settings form could not be saved (its address contained the admin URL twice).
* Fixed: a failed "Revoke connection" shows an error notice instead of a blank page, and the website stays connected.
* Security: the access token is no longer displayed on the settings page.
* Security: the settings and revoke forms are handled by dedicated, nonce-protected admin actions restricted to administrators.
* Changed: the Connect tab shows the token issue date in the site's date format and time zone.

= 0.3.0 =
* Changed: the contact form no longer changes the first and last name of the matching Contact or Lead; it sets the Website_Contact_Form__c Date/Time field (configurable) to the submission date and time.
* Changed: the form gives the same reply whether or not the email address is found in SalesForce.
* Changed: PHP 8.2 or higher is required.
* Added: login URL setting, for sandboxes (test.salesforce.com) and My Domain.
* Added: contact form field setting.
* Added: retries, timeouts and clear error messages for SalesForce requests; expired sessions are refreshed automatically.
* Added: submit button, button attribute and help texts for the form blocks; the form requires an email field.
* Security: the OAuth login uses a random state and a new PKCE verifier for each login, and only administrators can connect the website.
* Security: the client secret is no longer displayed in the settings page, and the token and settings are no longer autoloaded.
* Removed: the Code Challenge and Code Verifier settings, now generated automatically.

= 0.2.0 =
* Added form and field blocks

= 0.1.0 =
* Basic connection to a SalesForce instance

== Upgrade Notice ==

= 0.3.1 =
Fixes saving the settings form and no longer displays the access token. Recommended for all users.

= 0.3.0 =
Before upgrading, create the Website_Contact_Form__c Date/Time field on Contact and Lead in SalesForce: the contact form now writes the submission date there. Requires PHP 8.2. Your client ID and secret are kept.
