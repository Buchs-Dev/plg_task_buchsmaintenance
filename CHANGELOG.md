# Changelog

## 0.1.3

- Security: task output lines are HTML-escaped, and scrubText() now decodes entities before stripping
  tags, so vendor-supplied text cannot inject markup into the admin or notification mails.

## 0.1.2

- The run log is now also returned as task output, so it appears in the "Run Task" dialog and in
  Joomla's scheduler notification emails ({TASK_OUTPUT}). No need to open log files on the server.

## 0.1.1

- Fix: installation failed with a PHP fatal error ("define the same property ($minimumPhp)") because
  script.php redeclared properties of Joomla's InstallerScriptTrait. Minimum versions are now set in
  the constructor.
- Add a regression test that loads script.php against the Joomla 6.2.2 installer trait.

## 0.1.0 (not installable, superseded by 0.1.1)

First Phase 1 implementation.

- Scheduled task routine "Check for updates": native core and extension discovery,
  complete/partial/failed status, security alerts with deduplication and escalation, weekly
  digest, repeated-failure alert, retention.
- Scheduled task routine "Send test email".
- Email links to the native Joomla Update and Extensions → Update screens. No installation.
- English and Danish language files.
- MySQL and PostgreSQL schema. Tables are kept on uninstall.
- Build/validation script, CI and tagged release workflow with `updates.xml`.
