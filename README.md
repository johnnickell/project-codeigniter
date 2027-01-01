<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/fight-dark.svg">
  <img src="docs/assets/fight-light.svg" alt="Fight CodeIgniter Starter" width="440">
</picture>

# Fight CodeIgniter Starter

[![Build](https://github.com/johnnickell/project-codeigniter/actions/workflows/build.yml/badge.svg?branch=develop)](https://github.com/johnnickell/project-codeigniter/actions/workflows/build.yml)
[![PHP 8.5.14](https://img.shields.io/badge/PHP-8.5.14-777BB4?logo=php&logoColor=white)](composer.json)
[![CodeIgniter 4](https://img.shields.io/badge/CodeIgniter-4-334155)](composer.json)

Build a CodeIgniter application with Spark commands, a React client and PostgreSQL account storage.
[Fight Common](https://github.com/johnnickell/fight-common) provides validation and messaging.
[Fight AccessControl](https://github.com/johnnickell/fight-access-control) handles identity and permissions.

[Quick start](#quick-start) · [Account setup](docs/engineering/LOCAL_ACCOUNT.md) · [Local tooling](docs/engineering/LOCAL_TOOLING.md) · [Task board](planning/tasks/BOARD.md)

## Quick start

Install Docker with Compose and the [local tools](docs/engineering/LOCAL_TOOLING.md).
From the main checkout, run the following commands.

```sh
fight-project project-codeigniter up --main
./bin/composer install --no-interaction --prefer-dist --no-progress
./bin/build
```

Use loopback HTTP for the smoke check only. Set up the enrolled HTTPS origin before entering credentials.

## Invite the first local administrator

Follow the [account guide](docs/engineering/LOCAL_ACCOUNT.md) to prepare the database and capture the invitation.
On an eligible installation with no Users, replace the example address with your own.

```sh
./bin/spark access:bootstrap:admin admin@example.com --confirm
```

Keep the User ID for recovery. The account stays pending until the recipient activates it.

## Development

| Command | Purpose |
| --- | --- |
| `./bin/build` | Run the selected checks |
| `./bin/phpunit` | Run PHP tests in the prepared checkout |
| `./bin/planning-check` | Check planning records offline |
