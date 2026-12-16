# Worklog — Construction Work Management

A web application for managing construction estimates, analyzing team messages with AI, confirming completed work, and generating construction work acts.

## Features

- Upload and manage construction estimates.
- Import team messages from JSON files.
- Analyze team messages using an external AI service.
- Generate work proposals linked to their original messages.
- Review, edit, confirm, and reject proposed work.
- Resolve unclear messages manually.
- Track confirmed and reserved work quantities.
- Create work acts from confirmed work.
- Track act statuses: Draft, Sent, Approved, and Cancelled.
- Reserve confirmed quantities in work acts to prevent over-allocation.
- Support additional work not included in the original estimate.
- Preserve unit price snapshots in already created acts.
- Calculate act subtotals, VAT, and totals.

## Tech Stack

### Backend
- PHP 8.4
- Symfony 7.4
- Doctrine ORM 3.8
- Doctrine Migrations
- PostgreSQL 16
- Composer 2
- PHPUnit 11
- PHPStan
- PHP-CS-Fixer
- Rector

### Frontend
- React 19
- TypeScript
- Vite 8

### Infrastructure
- Docker
- Docker Compose
- Nginx 1.28
- PHP-FPM
- PostgreSQL 16

## Requirements

Make sure the following tools are installed:

- Docker
- Docker Compose
- Node.js
- npm

## Project Structure

```text
.
├── backend/                  # Symfony application
│   ├── config/               # Symfony configuration
│   ├── migrations/           # Doctrine migrations
│   ├── public/               # Application entry point
│   ├── src/
│   │   ├── Controller/       # API controllers
│   │   ├── Entity/            # Doctrine entities
│   │   ├── Repository/        # Database repositories
│   │   └── Service/           # Business logic
│   └── tests/                 # PHPUnit tests
├── frontend/                 # React application
├── docker/
│   ├── nginx/                 # Nginx configuration
│   └── php/                   # PHP Docker image
├── dani/                      # Sample JSON input data
├── compose.yaml
└── README.md
```

## Installation and Startup

### 1. Clone the repository

```bash
git clone <repository-url>
cd <project-directory>
```

### 2. Configure environment variables

Create a `.env` file in the project root, next to `compose.yaml`.

Example:

```dotenv
POSTGRES_DB=adamant
POSTGRES_USER=adamant
POSTGRES_PASSWORD=change_me
POSTGRES_PORT=5432
```

Configure the Symfony database connection in `backend/.env.local`:

```dotenv
DATABASE_URL="postgresql://adamant:change_me@db:5432/adamant?serverVersion=16&charset=utf8"
APP_SECRET=replace_with_a_random_secret
```

Use the same database name, username, and password in both configuration files.

The hostname `db` is the Docker Compose service name used for communication between containers.

**Important:** Never commit `.env`, `.env.local`, API keys, passwords, or other secrets to the repository.

### 3. Build and start Docker containers

From the project root:

```bash
docker compose up -d --build
```

This starts the following services:

| Service | Description |
|---|---|
| `php` | PHP 8.4-FPM application container |
| `nginx` | Web server |
| `db` | PostgreSQL 16 database |

Check running containers:

```bash
docker compose ps
```

### 4. Install backend dependencies

```bash
docker compose exec php composer install
```

### 5. Run database migrations

```bash
docker compose exec php php bin/console doctrine:migrations:migrate
```

### 6. Install frontend dependencies

Open another terminal:

```bash
cd frontend
npm install
```

### 7. Start the frontend development server

```bash
npm run dev
```

Vite will display the local development URL in the terminal.

By default:

```text
http://localhost:5173
```

## Accessing the Application

- Backend API: http://localhost:8080
- Frontend development server: http://localhost:5173

The frontend runs separately from Docker using Vite.

## Testing

The backend uses PHPUnit 11.

Tests run against a separate PostgreSQL database to avoid modifying development data.

### 1. Create the test database

After starting Docker containers, create the test database:

```bash
docker compose exec db psql -U adamant -d postgres \
  -c "CREATE DATABASE adamant_test OWNER adamant;"
```

This command is required only once for a fresh database volume.

### 2. Configure the test environment

The backend uses `.env.test` for test-specific configuration.

The Doctrine test configuration appends `_test` to the database name, so the test environment uses `adamant_test`.

### 3. Run test migrations

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
```

### 4. Run PHPUnit

```bash
docker compose exec -e APP_ENV=test php php bin/phpunit
```

Run a specific test class:

```bash
docker compose exec -e APP_ENV=test php php bin/phpunit tests/Service/ActServiceTest.php
```

The test suite covers:

- Work availability and quantity reservations.
- Work act creation and quantity validation.
- Price snapshots.
- Additional work and VAT calculations.
- Act cancellation and reuse of additional work.
- Act status transitions.

## Useful Commands

### Backend

Clear Symfony cache:

```bash
docker compose exec php php bin/console cache:clear
```

Check available routes:

```bash
docker compose exec php php bin/console debug:router
```

Check Doctrine migration status:

```bash
docker compose exec php php bin/console doctrine:migrations:status
```

Run PHPStan:

```bash
docker compose exec php vendor/bin/phpstan analyse -c phpstan.dist.neon
```

Check PHP code style:

```bash
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
```

Apply PHP code style fixes:

```bash
docker compose exec php vendor/bin/php-cs-fixer fix
```

### Frontend

Build the production frontend bundle:

```bash
cd frontend
npm run build
```

Run the linter:

```bash
npm run lint
```

## AI Configuration

The application uses an external AI service to analyze imported team messages and generate work proposals.

Configure the required API credentials and service settings in the backend environment configuration.

AI-generated proposals are suggestions, not final decisions. An engineer must review and confirm proposed work before it can be used to create work acts.

If AI extraction fails or returns invalid data, the engineer should be able to review and process work manually.

## Core Workflow

1. Import a construction estimate.
2. Import team messages.
3. Run AI analysis to generate work proposals.
4. Review and correct proposed work.
5. Confirm completed work.
6. Create work acts from confirmed quantities.
7. Send and approve work acts.

Work acts preserve price snapshots so that subsequent changes to estimate prices do not modify previously created acts.

Draft, Sent, and Approved acts reserve confirmed quantities. Cancelled acts release their reservations.

## Current MVP Limitations

This project focuses on the core workflow of estimate-based construction work management.

Some operations require manual review by an engineer, especially when messages contain ambiguous quantities, unclear descriptions, or work that cannot be reliably matched to an estimate item.

AI-generated proposals must be reviewed before confirmation.

The application is an MVP and is not yet configured as a production deployment. Features such as authentication, role-based access control, CI/CD, monitoring, and production infrastructure are outside the current scope.