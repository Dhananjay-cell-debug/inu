# INU Media WordPress

The WordPress side of INU Media: theme, plugins and the built site files. WordPress core 7.1.2 is not included.

Restore:
1. Make a fresh WordPress 7.1.2 site (PHP 8.2, table prefix `wp_`).
2. Copy everything in `public/` over its web root.
3. Import `safe-settings.sql` into its database, then sign in with the new site's own account.

Not here on purpose, because this repository is public: `wp-config.php`, the full database, accounts, passwords and enquiries.
A full database backup is kept on the owner's PC (`backups/`).
