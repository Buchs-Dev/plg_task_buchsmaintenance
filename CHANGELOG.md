# Changelog

## 0.1.0 (unreleased)

First Phase 1 implementation.

- Scheduled task routine "Check for updates": native core and extension discovery,
  complete/partial/failed status, security alerts with deduplication and escalation, weekly
  digest, repeated-failure alert, retention.
- Scheduled task routine "Send test email".
- Email links to the native Joomla Update and Extensions → Update screens. No installation.
- English and Danish language files.
- MySQL and PostgreSQL schema. Tables are kept on uninstall.
- Build/validation script, CI and tagged release workflow with `updates.xml`.
