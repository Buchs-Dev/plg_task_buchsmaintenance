# Releasing

1. Bump `<version>` in `plugins/task/buchsmaintenance/buchsmaintenance.xml`.
2. Add `plugins/task/buchsmaintenance/sql/updates/mysql/<version>.sql` and
   `plugins/task/buchsmaintenance/sql/updates/postgresql/<version>.sql`. A comment is enough when
   the schema is unchanged; Joomla records the schema version from the highest file.
3. Update `CHANGELOG.md` and run `composer test && php packaging/build.php`.
4. Commit, then tag and push: `git tag v<version> && git push origin main v<version>`.
5. The `Release` workflow then:
   - runs the tests;
   - builds the ZIP, failing if the tag and manifest versions differ;
   - publishes the GitHub release with `plg_task_buchsmaintenance.zip`, the versioned ZIP and its
     `.sha256`;
   - commits the new version, download URL and SHA-256 to `updates.xml` on `main`.

Sites then see the update under System → Update → Extensions, served by
`https://raw.githubusercontent.com/Buchs-Dev/plg_task_buchsmaintenance/main/updates.xml`.

## If the repository is private

Raw GitHub URLs and release downloads are not reachable without a token in a private repository.
**Never** put a GitHub PAT in `updates.xml`, the manifest or the plugin. Choose one of:

- make the repository public (the code holds no secrets);
- publish `updates.xml` and the ZIPs to a public static location you control over HTTPS, e.g. a
  `downloads/` folder on api.buchs.dk, and change the `<server>` URL in the manifest;
- skip the update server and install new ZIPs manually. This always works as a fallback.

The `<server>` URL in the manifest only takes effect on sites after they install a version that
contains it.
