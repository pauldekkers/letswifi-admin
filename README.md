# Let's wifi admin

The Lets's wifi admin panel is a frontend panel where eduroam administrators can manage signed in users and configure realms. 

This portal is deprecated, in favor of the admin functionalities in the new letswifi-portal. It receives limited maintenance for legacy deployments.

## Prerequisites

- [Docker](https://docs.docker.com/engine/install/)
- [Docker Compose](https://docs.docker.com/compose/install/)

Use `docker compose up -d` to create and build the development environment.

An entry in your hostsfile is still required for things to work. An example entry would look like:

```
127.0.0.1 ibuildings.localhost
```

## Getting started

In order to start the development environment, run `docker compose up -d`. This will build and start the containers that are
used in development to run the application.

# Install dependencies
```
docker compose exec app sh -c 'composer install'

docker compose exec app sh -c 'yarn install'
```

# Install database and migrations

The main database tables can be obtained by downloading 
```
wget https://raw.githubusercontent.com/geteduroam/letswifi-portal/main/sql/letswifi.mysql.sql
```

To then import it from the file into the database use:
```
docker compose cp ./letswifi.mysql.sql database:/

docker compose exec app sh -c 'bin/console --env=dev doctrine:database:drop'

docker compose exec app sh -c 'bin/console --env=dev doctrine:database:create'

docker compose exec database sh -c 'mysql app < ./letswifi.mysql.sql' 
```

After that the migrations can be run by using:
```
docker compose exec app sh -c 'bin/console --env=dev doctrine:migrations:migrate'
```

The application is now up and running and can be accessed at
[https://ibuildings.localhost/](https://ibuildings.localhost). Note that in development the `index.php`
front controller is used automatically, so you don't have to include `/index.php/` in the URLs.

To get started with a default user with all admin rights (user id: super@super.nl) load the following fixture into the contact table:
```
docker compose exec app sh -c 'bin/console --env=dev --append doctrine:fixtures:load'
```

# Security
Authentication is not done by the application itself. The web server in front
of it must authenticate the user (we use the Shibboleth SP, `mod_shib`) and pass
the user's identifier in the `REMOTE_USER` server variable. Symfony's
`remote_user` authenticator looks that value up in the `userId` column of the
`contact` table; unknown users get a 401.

Example Apache configuration:

```apache
<Location />
    AuthType shibboleth
    ShibRequestSetting requireSession true
    Require shib-session
    # Fill REMOTE_USER with eduPersonPrincipalName (as mapped in attribute-map.xml)
    ShibUseHeaders Off
</Location>
```

and in `shibboleth2.xml` make sure `REMOTE_USER` contains the attribute that
matches `contact.userId`, e.g. `<ApplicationDefaults REMOTE_USER="eppn" ...>`.

`/logout` clears the Symfony session and then redirects to `LOGOUT_TARGET`
(default `/Shibboleth.sso/Logout`) so the SP session ends as well.

## Local development
There is no Shibboleth SP in the development containers. To log in locally, set
`REMOTE_USER` yourself in your local copy of `docker/caddy/Caddyfile` (do not
commit this):

```
php_fastcgi unix//var/run/php/php-fpm.sock {
    trusted_proxies private_ranges
    env REMOTE_USER super@super.nl
}
```

# Database restore
After restoring a database backup (for example on another server), run the
migrations:
```
bin/console doctrine:migrations:status
bin/console doctrine:migrations:migrate
```
If `status` shows the first migration (`Version20230316140730`) as new while
its tables already exist, mark it as done first with
`bin/console doctrine:migrations:version "DoctrineMigrations\Version20230316140730" --add`.

The view `realm_signing_user` (the "User accounts" page) needs special
attention. A view normally runs with the rights of the database account that
created it (its `DEFINER`). If that account does not exist on the new server,
every query on the view fails with `1045 Access denied` and the "User
accounts" page shows an internal error, while the rest of the application
works. Migration `Version20261215120000` recreates the view with
`SQL SECURITY INVOKER`, so it runs with the rights of the user querying it.
Migration `Version20261216120000` adds the column `id` (realm, `:` and
requester), so someone with accounts in more than one realm is shown, and
revoked, per realm. If the application's database user is not allowed to
create views, run this once as a database administrator:
```sql
CREATE OR REPLACE SQL SECURITY INVOKER VIEW realm_signing_user AS
  SELECT CONCAT(realm, ':', requester) AS id,
         requester, realm, COUNT(sub) AS accounts, COUNT(revoked) AS closed_accounts,
         MIN(issued) AS first_issued, MAX(expires) AS last_valid
  FROM realm_signing_log GROUP BY requester, realm;
```

The view is computed from `realm_signing_log` on every query. Migration
`Version20261215130000` adds the index `idx_realm_signing_user` on
(`requester`, `realm`, `issued`, `expires`, `revoked`, `sub`), which makes the
"User accounts" page about 5 times faster (tested with 300,000 certificates).
The index must contain all these columns: without one of them it is slower
than no index at all. If the application's database user cannot create
indexes, run as a database administrator:
```sql
CREATE INDEX IF NOT EXISTS idx_realm_signing_user
  ON realm_signing_log (requester, realm, issued, expires, revoked, sub);
```

The "Pseudo accounts" and "User accounts" pages hide accounts that expired
more than 6 months ago. Migration `Version20261215140000` adds the indexes
`idx_realm_signing_log_expires` (`expires`) and
`idx_realm_signing_log_realm_expires` (`realm`, `expires`) for this; without
them the "Pseudo accounts" page reads every row and takes seconds instead of
milliseconds. By hand:
```sql
CREATE INDEX IF NOT EXISTS idx_realm_signing_log_expires ON realm_signing_log (expires);
CREATE INDEX IF NOT EXISTS idx_realm_signing_log_realm_expires ON realm_signing_log (realm, expires);
```
Mark migrations you applied by hand as done with
`bin/console doctrine:migrations:version "DoctrineMigrations\<name>" --add`.
