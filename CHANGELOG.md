# Changelog

All notable changes to `pn_utilities` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versions follow the TYPO3 core version the extension targets.

## [Unreleased]

## [14.3.4] – 2026-12-10

### Fixed

- **Administration > Backend users**: when the password reset mail cannot be
  sent, the module shows an error message and logs the transport error,
  instead of an exception page after the user was already created.

## [14.3.3] – 2026-12-10

### Added

- **Administration > Backend users**: user managers can switch off the MFA of
  a user who lost their authenticator. Users with MFA get the label *MFA*.
- **Administration > Backend users**: *Log in as* lets user managers work as
  one of the users they manage, like the core's switch user for admins.
  Switched off by default with the new setting `switchUser`, and only active
  together with `userManagement`.

## [14.3.2] – 2026-11-25

### Changed

- `composer.json` sets `extra.typo3/cms.skip-ter-packagist-import`.

## [14.3.1] – 2026-11-25

### Security

- **Administration > Backend users**: the email address of an existing user
  can no longer be changed. A user manager could set it to their own address,
  send the password reset link there and log in as that user.
- **Administration > Backend users**: users with permissions on their own
  record (DB or file mounts, modules, languages or TSconfig) are no longer
  listed, so taking over or editing them cannot extend a manager's rights.
- **Administration > Backend users**: new usernames may only contain lowercase
  letters, digits and `. _ @ -`, and may not start with `_`.

### Changed

- **Content > Tools** shows 100 pages per page, and only builds frontend links
  for the pages it shows.
- **Content > Tools** has the module identifier `pn_stale_pages` and the path
  `/module/pn-utilities/stale-pages`. `web_utilitiesTools` still works as a
  route alias; bookmarks to the old URL do not.
- `pn:powermail:convert` requires `--path` unless `--dry-run` is used; the
  default `EXT:base_sitepackage/Resources/Private/Forms/` is gone. The
  recipient fallback no longer reads `[EXT][powermailDevelopContextEmail]`.
- Requires PHP 8.3, like `proudnerds/pn-backend-manual`.

## [14.3.0] – 2026-11-25

First release as a separate package; earlier history comes from the
typo3-seed installation.

### Added

- **Content > Tools**: pages that have not been changed for a given number of
  days, including translations and hidden pages
- **Administration > Backend users**: backend user management for non-admins,
  limited to groups marked as assignable
- Extension configuration `stalePages` and `userManagement` to switch each
  module on or off
- Command `pn:powermail:convert`
- Editor manual as a dashboard widget

[Unreleased]: https://github.com/proudnerds-typo3/pn_utilities/compare/14.3.4...HEAD
[14.3.4]: https://github.com/proudnerds-typo3/pn_utilities/compare/14.3.3...14.3.4
[14.3.3]: https://github.com/proudnerds-typo3/pn_utilities/compare/14.3.2...14.3.3
[14.3.2]: https://github.com/proudnerds-typo3/pn_utilities/compare/14.3.1...14.3.2
[14.3.1]: https://github.com/proudnerds-typo3/pn_utilities/compare/14.3.0...14.3.1
[14.3.0]: https://github.com/proudnerds-typo3/pn_utilities/releases/tag/14.3.0
