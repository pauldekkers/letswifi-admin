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
