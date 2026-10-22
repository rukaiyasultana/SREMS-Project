# Smart Real Estate Management System (SREMS)

A web-based real estate management application designed to centralize property management, customer requests, bookings, appointments, installments, payments, and management reporting.

## 1. Project Overview

Real estate businesses often manage property records, customer interactions, booking requests, and payment information using disconnected tools. This can cause inconsistent records, missed follow-ups, and difficulties tracking financial activities.

SREMS aims to organize these activities through a centralized web application with a React frontend, Laravel backend, and relational database.

## 2. Technology Stack

### Frontend

- React 19
- Vite 8
- Tailwind CSS 4
- Axios
- React Router 7

### Backend

- Laravel 13
- PHP 8.4
- Laravel Sanctum

### Database

- MySQL/MariaDB

### Development Tools

- Visual Studio Code
- PowerShell
- Composer
- Node.js and npm
- Git and GitHub

A Python-based AI service directory is also present in the repository. Its implementation and integration status must be verified separately.

## 3. Main Features

### Authentication and User Management

- User login and logout.
- Authenticated API access.
- Authorized account creation.
- Backend validation and access controls.

### Property Management

- Property listing and detail retrieval.
- Property creation and updates.
- Property deletion.
- Property image upload and management.
- Property-status validation.

### Booking Management

- Booking request submission.
- Booking retrieval.
- Booking review.
- Booking cancellation.

### Appointment Management

- Appointment request submission.
- Appointment retrieval.
- Appointment review.
- Appointment cancellation.

### Installment and Payment Management

- Installment-plan management.
- Payment submission and review.
- Payment approval or rejection.
- Outstanding-balance validation.
- Payment receipt downloads.

### Reporting

- Management report summary endpoint.
- Backend access restrictions for protected reporting operations.

The exact behavior of each feature depends on the current backend implementation and its authorization rules.

## 4. Project Structure

The repository contains the following main components:

```text
SREMS/
├── backend/
│   ├── app/
│   │   ├── Http/
│   │   │   └── Controllers/
│   │   └── Models/
│   ├── database/
│   │   └── migrations/
│   ├── routes/
│   │   └── api.php
│   ├── tests/
│   │   └── Feature/
│   ├── phpunit.xml
│   └── ...
├── frontend/
│   ├── src/
│   ├── package.json
│   └── ...
├── ai-service/
│   ├── app/
│   ├── data/
│   ├── notebooks/
│   ├── tests/
│   ├── main.py
│   └── requirements.txt
├── docs/
│   ├── API_DESIGN.md
│   ├── ARCHITECTURE.md
│   ├── DATABASE_DESIGN.md
│   ├── PROJECT_OVERVIEW.md
│   ├── REQUIREMENTS.md
│   ├── SECURITY.md
│   └── TEST_PLAN.md
└── README.md
```

This structure summarizes the intended and currently documented components. Individual files and integrations should be checked against the repository before deployment.

## 5. Requirements

Install or configure the following:

- PHP version compatible with the backend's Composer requirements.
- Composer.
- Node.js and npm.
- MySQL or MariaDB.
- Git.
- A compatible web browser.

The local development environment used for this project includes PHP 8.4 and XAMPP MySQL.

## 6. Backend Setup

Open PowerShell and navigate to the backend directory:

```powershell
Set-Location "D:\BAUST\Rukaiya Project\Web Sessional\SREMS\backend"
```

Install PHP dependencies:

```powershell
& "C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe" "C:\ProgramData\ComposerSetup\bin\composer.phar" install
```

If Composer is available directly in the terminal, you can instead run:

```powershell
composer install
```

Configure the backend environment using the project's `.env.example` as a reference, if available. Set the application key, database connection, and other required environment values.

Create the `srems_db` database in MySQL if it does not already exist. Do not recreate or reset an existing database containing project records.

Run database migrations only after reviewing the pending migrations and confirming the correct database connection:

```powershell
& "C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe" artisan migrate
```

Start the Laravel development server:

```powershell
& "C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe" artisan serve
```

The default development address is usually `http://127.0.0.1:8000`.

## 7. Frontend Setup

Open a separate PowerShell terminal:

```powershell
Set-Location "D:\BAUST\Rukaiya Project\Web Sessional\SREMS\frontend"
```

Install frontend dependencies:

```powershell
npm install
```

Start the development server:

```powershell
npm run dev
```

Use the local URL printed by Vite in the terminal.

Ensure the frontend API configuration points to the correct backend address.

## 8. Testing

### Backend tests

Run from the backend directory:

```powershell
& "C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe" artisan test
```

The last recorded result during development was 42 passing tests and 108 assertions. Rerun the tests to verify the current code.

### Frontend linting

Run from the frontend directory:

```powershell
npm run lint
```

### Frontend production build

```powershell
npm run build
```

Use the isolated test database configuration for automated tests. Never use destructive database-reset commands against the working development database.

## 9. Documentation

Detailed project documentation is available in the `docs/` directory:

- `PROJECT_OVERVIEW.md` — Project purpose, scope, and current status.
- `REQUIREMENTS.md` — Functional and non-functional requirements.
- `DATABASE_DESIGN.md` — Main database entities and relationships.
- `API_DESIGN.md` — API endpoint overview.
- `ARCHITECTURE.md` — Application architecture and request flow.
- `SECURITY.md` — Security guidelines and production considerations.
- `TEST_PLAN.md` — Testing strategy and verification steps.

## 10. Security and Data Protection

- Keep `.env` files and credentials private.
- Use backend authorization for sensitive operations.
- Verify payment amounts and installment balances before approval.
- Protect payment receipts and uploaded files.
- Back up existing records before significant changes.
- Use HTTPS and appropriate production configuration when deploying.
- Review migrations before applying database changes.

## 11. AI Features — Development Status

The project proposal identifies the following potential intelligent features:

- AI-based property recommendations.
- Lead scoring.
- Payment risk prediction.
- Property demand analytics.

These are planned capabilities until their implementation, testing, and integration with the main application have been verified. The presence of the `ai-service` directory alone does not confirm that these features are operational.

## 12. Future Improvements

Potential areas for further development include:

- Customer-facing property browsing.
- Enhanced booking and appointment workflows.
- Online payment integration.
- Messaging and customer notifications.
- Expanded reports and analytics.
- Verified AI-service integration.
- Additional automated and end-to-end tests.
- Production deployment and monitoring.

## 13. Project Status

SREMS has an established Laravel and React/Vite foundation with API endpoints for several core real estate management workflows.

Before release, verify all documented endpoints, role permissions, payment and booking rules, frontend behavior, automated test results, and production configuration against the actual implementation.

## 14. License

Add the applicable project license here if and when one is selected.
