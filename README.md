# JobBoard API

A **Job Board REST API** built with Laravel, demonstrating real-world backend development skills including authentication, RBAC, caching, testing, and containerisation.

## 🚀 Live API Documentation

> Swagger UI: `http://52.35.164.41/api/documentation`

---

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 13 (PHP 8.3) |
| Authentication | Laravel Sanctum (Token-based) |
| Authorisation | Custom RBAC Middleware |
| Database | MySQL 8.0 |
| Caching & Queues | Redis |
| Containerisation | Docker + Docker Compose |
| Testing | PHPUnit (54 tests) |
| API Docs | Swagger / OpenAPI 3.0 |
| Web Server | Apache |

---

## 📋 Features

- **Token authentication** via Laravel Sanctum
- **Role-Based Access Control** — Admin, Employer, Candidate
- **Job listings** with filters (location, type, category, search); expired jobs are hidden
- **Redis caching** on job and category listings, refreshed when data changes
- **Rate limiting** — 5/min for login and registration, 60/min for the API
- **Queued emails** to candidates when their application status changes
- **Job applications** with status tracking (pending → reviewed → accepted/rejected)
- **54 PHPUnit tests** covering auth, RBAC, jobs, applications, categories, caching and rate limits
- **Swagger UI** for interactive API documentation
- **Dockerised** — app, queue worker, MySQL and Redis

---

## 🗂 API Endpoints

### Auth
| Method | Endpoint | Access | Description |
|---|---|---|---|
| POST | `/api/auth/register` | Public | Register as Employer or Candidate |
| POST | `/api/auth/login` | Public | Login and get token |
| GET | `/api/profile` | Auth | Get user profile |
| POST | `/api/auth/logout` | Auth | Logout |

### Jobs
| Method | Endpoint | Access | Description |
|---|---|---|---|
| GET | `/api/jobs` | Public | List jobs (filter by location, type, category) |
| GET | `/api/jobs/{id}` | Public | Get single job |
| POST | `/api/jobs` | Employer | Create job |
| PUT | `/api/jobs/{id}` | Employer | Update own job |
| DELETE | `/api/jobs/{id}` | Employer, Admin | Delete own job (admins: any job) |
| GET | `/api/my-jobs` | Employer | List own jobs |

### Applications
| Method | Endpoint | Access | Description |
|---|---|---|---|
| POST | `/api/jobs/{id}/apply` | Candidate | Apply for a job |
| GET | `/api/my-applications` | Candidate | View own applications |
| DELETE | `/api/applications/{id}` | Candidate | Withdraw application |
| GET | `/api/jobs/{id}/applications` | Employer | View job applications |
| PUT | `/api/applications/{id}/status` | Employer | Update application status |
| GET | `/api/applications` | Admin | View all applications |

### Categories
| Method | Endpoint | Access | Description |
|---|---|---|---|
| GET | `/api/categories` | Public | List categories |
| POST | `/api/categories` | Admin | Create category |
| DELETE | `/api/categories/{id}` | Admin | Delete category (only if it has no jobs) |

---

## ⚡ Quick Start

### Prerequisites
- Docker
- Docker Compose

### Setup

```bash
# Clone the repo
git clone https://github.com/ravi0js/jobboard-api.git
cd jobboard-api

# Copy environment file
cp .env.example .env

# Start the app, MySQL and Redis, and wait until they are ready
docker compose up -d --build --wait app mysql redis

# Install PHP dependencies
docker compose exec app composer install

# Generate app key
docker compose exec app php artisan key:generate

# Run migrations and seed
docker compose exec app php artisan migrate --seed

# Start the queue worker
docker compose up -d
```

### Access
- **API Base URL:** `http://localhost:8000/api`
- **Swagger Docs:** `http://localhost:8000/api/documentation`

---

## 🧪 Running Tests

The tests use a separate database. Create it once:

```bash
docker compose exec mysql mysql -uroot -psecret -e "CREATE DATABASE IF NOT EXISTS jobboard_testing; GRANT ALL ON jobboard_testing.* TO 'jobboard'@'%';"
```

Then run:

```bash
docker compose exec app php artisan test
```

## ✉️ Emails

By default emails are written to `storage/logs/laravel.log`. To send real ones, set `MAIL_MAILER=smtp` and the other `MAIL_*` settings in `.env`, then restart the `queue` container.


## 🏗 Architecture

```text
app/
├── Http/
│   ├── Middleware/
│   │   └── RoleMiddleware.php          # RBAC
│   └── Controllers/
│       └── Api/
│           ├── AuthController.php
│           ├── CategoryController.php
│           ├── JobController.php
│           └── JobApplicationController.php
├── Models/
│   ├── User.php
│   ├── Job.php
│   ├── JobApplication.php
│   ├── Role.php
│   └── Category.php
├── Notifications/
│   └── ApplicationStatusUpdated.php   # Queued status email
├── database/
│   ├── migrations/                     # All table migrations
│   ├── factories/                      # Test factories
│   └── seeders/                        # Role, Category seeders
├── routes/
│   └── api.php                         # All API routes
├── tests/
│   └── Feature/
│       ├── AuthTest.php
│       ├── CategoryTest.php
│       ├── JobTest.php
│       ├── JobApplicationTest.php
│       └── RateLimitTest.php
├── docker-compose.yml
└── Dockerfile
```

## 👤 Test Credentials (local only, after seeding)

| Role | Email | Password |
|---|---|---|
| Admin | admin@jobboard.com | password |
| Employer | employer@jobboard.com | password |
| Candidate | candidate@jobboard.com | password |

---

## 📄 License

MIT
