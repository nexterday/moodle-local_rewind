# Upgrading

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Versions recorded earlier stay readable. Each one carries the number of its format.

## Removing Rewind

Uninstalling deletes all versions and checkpoints. The activities themselves do not change.

## For developers

Changes to the hook `\local_rewind\hook\register_adapters`, the class `\local_rewind\local\adapter\base` and
`\local_rewind\api` are listed here by version.
