# Changelog

## [1.4.0] - 2027-01-01

### Changed
- All admin texts are in Arabic when the admin language is Arabic.
- Login and checkout code windows, their messages and the code SMS are in Arabic when the shop page is in Arabic.
- Alerts to the shop owner are in Arabic when the admin language is Arabic.
- An Arabic SMS can use more credits than an English one. This is also true for the code SMS.
- New installs: the Arabic texts start with the greeting, then the name.

## [1.3.0] - 2026-12-30

### Changed
- A notice shows when kwtSMS refuses the saved API username or API password.
- Checkout and account pages wait at most 5 seconds for kwtSMS.

### Fixed
- Bug fixes.

## [1.2.2] - 2026-12-29

### Changed
- The SMS log shows *** in place of verification codes, also for messages of earlier versions.
- Gateway login: a connection problem has its own message.

### Fixed
- Bug fixes.

## [1.2.1] - 2026-12-25

### Fixed
- Bug fixes.

## [1.2.0] - 2026-12-24

### Upgrade steps
- Copy the new files over the old ones, as the README says. Do not upgrade through Extensions > Installer: from 1.1.1 that deletes your settings and templates.
- Open the kwtSMS module page once after the update.
- Check which alerts are switched on. On OpenCart 4.1 they start sending when you open the module page. A CAPTCHA on your sign-up, review and return forms stops fake entries that use credits.
- The abandoned cart cron address has a new form. If you call it directly, copy the new one from the module page. OpenCart's own cron job and the command line need no change.
- If you use OTP, open the module settings and click Save once.
- If the new cron address field does not show, refresh the theme cache.

### Changed
- Settings, templates, gateway login, campaigns and SMS log are kept when the module is uninstalled.
- Module colours are theme variables with the same default look, so a store theme can restyle them.
- Arabic: test mode, Sender ID and queue use the same words as the kwtSMS account.
- Welcome SMS and the admin alerts for new customers, reviews and returns stop at 30 an hour each.

### Fixed
- Bug fixes.

## [1.1.1] - 2026-11-07

### Added
- Integration name and version sent with requests.

### Changed
- Bundled kwtsms-php library updated.
- GPL-3.0 LICENSE file added.
- Release file renamed `kwtsms.ocmod.zip`; the README explains how to upgrade without losing settings.
- Tested on OpenCart 4.1.0.4.

## [1.1.0] - 2026-04-09

### Added
- Per-status SMS templates with reset to default.
- Customer welcome SMS and admin alerts for new customers, low stock, product reviews and returns.
- COD OTP verification, OTP on login and registration.
- Abandoned cart SMS recovery.
- Bulk SMS campaigns with preview and history.
- More settings and a country code dropdown.

### Changed
- Test gateway and dashboard improved.
- Tab order and sender ID dropdown refined.
- Bug fixes.

## [1.0.0] - 2026-04-05

### Added
- Initial release.
- SMS notifications on order status changes (customer and admin).
- Gateway login and test gateway.
- English and Arabic templates.
- SMS and debug logs.
- Dashboard with SMS analytics.
- Order status toggles, phone normalization and coverage check.
- Bulk SMS batching.
- Daily sync.
