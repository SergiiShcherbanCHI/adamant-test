# Worklog — Construction Work Management

A web application for managing construction estimates, analyzing team messages, confirming completed work, and generating work acts.

## Features

- Upload and manage construction estimates.
- Import team messages from a JSON file.
- Analyze messages using an AI service.
- Generate work proposals linked to their source messages.
- Review, edit, confirm, or reject proposed work.
- Resolve unclear messages manually.
- Create work acts from confirmed work.
- Track act statuses: Draft, Sent, Approved, and Cancelled.
- Reserve confirmed quantities in work acts to prevent over-allocation.
- Support additional work that is not included in the original estimate.
- Preserve unit price snapshots in already created acts.

## Tech Stack

### Backend
- PHP 8.4
- Symfony 7.4
- Doctrine ORM 3.8
- Doctrine Migrations
- PostgreSQL 16
- Composer 2
- PHP extensions: `intl`, `pdo_pgsql`, `opcache`, `zip`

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
├── backend/                 # Symfony application
├── frontend/                # React application
├── docker/
│   ├── nginx/                # Nginx configuration
│   └── php/                  # PHP Docker image
├── dani/                     # Data directory
├── compose.yml
└── README.md
```

## Installation and Startup

### 1. Clone the repository

```bash
git clone <repository-url>
cd <project-directory>
```

### 2. Configure environment variables

Create a `.env` file in the project root, next to `compose.yml`:

```dotenv
POSTGRES_DB=app
POSTGRES_USER=app
POSTGRES_PASSWORD=change_me
POSTGRES_PORT=5432
```

These variables are used by Docker Compose to configure PostgreSQL.

Configure the Symfony database connection in `backend/.env.local`:

```dotenv
DATABASE_URL="postgresql://app:change_me@db:5432/app?serverVersion=16&charset=utf8"
APP_SECRET=replace_with_a_random_secret
```

Use the same database name, username, and password in both configuration files.

The hostname `db` is the Docker Compose service name and is used for communication between containers.

**Important:** Do not commit `.env`, `.env.local`, API keys, passwords, or other secrets to the repository.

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

Vite will display the local development URL in the terminal. By default, it is usually:

```text
http://localhost:5173
```

## Accessing the Application

- Backend API: http://localhost:8080
- Frontend development server: http://localhost:5173

The frontend runs separately from Docker using Vite.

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

The application uses an external AI service to analyze team messages and generate work proposals.

Configure the required API credentials and service settings in the backend environment configuration. Do not store real API credentials in committed files.

## Current MVP Limitations

This project focuses on the core workflow of estimate-based construction work management.

Some operations still require manual review by an engineer, especially when messages contain ambiguous quantities, unclear descriptions, or work that cannot be reliably matched to an estimate item.

AI-generated proposals are suggestions and must be reviewed before confirmation.

The application is an MVP and is not yet configured as a production deployment.