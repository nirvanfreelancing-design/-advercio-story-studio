# Integration tests

`smoke.php` runs inside a real WordPress site through WP-CLI (`wp eval-file`).
Do not run it on a site you care about: it creates users, templates and posts.

Use the Docker harness, which builds a fresh site each time from the release ZIP:

```bash
npm run package && bin/wp-smoke.sh
```

See TESTING.md for what it covers.
