# ♻️ Eco Loop Campus

Backend and IoT telemetry platform that connects smart waste bins across a university campus to a central system, rewards students for recycling, and helps facility teams manage waste collection.

**Live:** https://eco-loop-campus.vercel.app

![Laravel](https://img.shields.io/badge/Laravel-11-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Database](https://img.shields.io/badge/TiDB-Cloud-DD0031)
![Deploy](https://img.shields.io/badge/Vercel-Serverless-000000?logo=vercel)

---

## Table of Contents

- [Features](#features)
- [Try the Demo](#try-the-demo)
- [Tech Stack](#tech-stack)
- [Architecture](#architecture)
- [Getting Started](#getting-started)
- [Deploying to Vercel](#deploying-to-vercel)
- [API Reference](#api-reference)
- [Testing with Postman](#testing-with-postman)
- [IoT Integration](#iot-integration)
- [Security](#security)

## Features

**Smart IoT bins**
- Send bin ID, weight, fill level and waste type as JSON over HTTPS.

**Students**
- Earn points automatically based on the weight and material deposited (plastic, paper, metal).
- Balance updates as deposits are processed.

**Admins and zone supervisors**
- Monitor fill levels by zone.
- Track collected weights and audit logs to plan emptying routes.
- Manage staff and supervisor accounts.

## Try the Demo

You can explore the live site at https://eco-loop-campus.vercel.app in three roles.

### 1. As an admin

Log in with the demo admin account:

| Field | Value |
|---|---|
| Email | `admin_test@gmail.com` |
| Password | `admin_test` |

> ⚠️ This is a public demo account for testing only. Do not use these credentials in a real deployment.

### 2. As a staff member

1. Log in as the admin (above).
2. Open the users section and add a new staff member or zone supervisor.
3. Log out and log in with the new account to see the dashboard from the staff point of view.

### 3. As a student

Log in with a student account to see the student side of the platform and the points earned from deposits.

### 4. Simulate a bin deposit

Send a telemetry request as a smart bin would. See [Testing with Postman](#testing-with-postman) for a ready-made request.

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 11 |
| Dashboard | Blade, Bootstrap 5 |
| Database | TiDB Cloud (serverless, MySQL-compatible) |
| Hosting | Vercel (`vercel-php` runtime) |
| Hardware | ESP32 / Raspberry Pi |

## Architecture

The system is event-driven and runs in a stateless serverless environment.

```mermaid
flowchart TD
    A[ESP32 / Raspberry Pi] -->|HTTPS POST JSON| B[Vercel: api/index.php]
    B -->|TrustProxies, forced HTTPS, CSRF exception| C[WasteTelemetryController]
    C -->|Validate input| D{{wasteDeposited event}}
    D --> E[Audit logging listener]
    D --> F[Points engine]
    E --> G[(TiDB Cloud)]
    F --> G
```

| Component | Responsibility |
|---|---|
| `WasteTelemetryController` | Receives and validates telemetry before processing |
| `wasteDeposited` event | Decouples ingestion from logging and point calculation |
| Auth and RBAC | Separates system admins, zone supervisors and students |
| Operations dashboard | KPIs, bins by zone, account management |

The database stores users and roles, bin readings and fill levels, and activity and points records.

## Getting Started

### Prerequisites

- PHP 8.2+
- Composer
- MySQL or a TiDB Cloud cluster

### Installation

```bash
git clone <repository-url>
cd <project-folder>

composer install
cp .env.example .env
php artisan key:generate
```

Set your database and mail credentials in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=<tidb-host>
DB_PORT=4000
DB_DATABASE=<database>
DB_USERNAME=<username>
DB_PASSWORD=<password>
MYSQL_ATTR_SSL_CA=<path-to-ca-bundle>

MAIL_MAILER=smtp
MAIL_HOST=<smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<username>
MAIL_PASSWORD=<password>
```

> For a local MySQL server, use port `3306` and remove `MYSQL_ATTR_SSL_CA`.

```bash
php artisan migrate
php artisan serve
```

## Deploying to Vercel

Add the environment variables above in the Vercel project settings, plus:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=<your-app-key>
APP_URL=https://eco-loop-campus.vercel.app
LOG_CHANNEL=stderr
VIEW_COMPILED_PATH=/tmp
```

Serverless adaptations used in this project:

| Adaptation | Reason |
|---|---|
| `apiPrefix: ''` in `bootstrap/app.php` | `vercel-php` strips the `/api` prefix from `SCRIPT_NAME` |
| `trustProxies(at: '*')` and `URL::forceScheme('https')` | Correct HTTPS URLs behind Vercel's proxy |
| Cache and compiled views in `/tmp` | The filesystem is read-only elsewhere |
| Logs sent to `stderr` | No persistent log files |
| CSRF exception for `waste-telemetry` | Devices have no web session or CSRF token |

## API Reference

| Type | Method | Endpoint | Description |
|---|---|---|---|
| IoT API | `POST` | `/api/waste-telemetry` | Receive sensor data and fire the deposit event |
| Auth | `POST` | `/login` | Dashboard login |
| Auth | `POST` | `/send_otp` | Email a one-time code (rate limited) |
| Admin | `POST` | `/users/store` | Add a staff member or zone supervisor with a generated password |

### Send telemetry

**Headers**

```
Content-Type: application/json
Accept: application/json
```

**Request**

```bash
curl -X POST https://eco-loop-campus.vercel.app/api/waste-telemetry \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"bin_id":"BIN-01","weight":2.45,"fill_level":75,"waste_type":"plastic"}'
```

| Field | Type | Description |
|---|---|---|
| `bin_id` | string | Bin identifier |
| `weight` | number | Deposited weight |
| `fill_level` | integer | Fill percentage |
| `waste_type` | string | Material, such as `plastic` |

**Response `200 OK`**

```json
{
  "status": "success",
  "message": "Telemetry data received successfully"
}
```

## Testing with Postman

A Postman collection with the bin telemetry request is included in this repository:

```
Eco-Loop-Campus.postman_collection.json
```

1. Open Postman and click **Import**.
2. Select the collection file above.
3. Open the **waste-telemetry** request, adjust the JSON body if you like (`bin_id`, `weight`, `fill_level`, `waste_type`), and click **Send**.
4. A `200 OK` response means the deposit was received. Then check the dashboard to see the effect.

## IoT Integration

ESP32 devices can use `HTTPClient` with `WiFiClientSecure`. On a Raspberry Pi, use Python `requests`:

```python
import requests

payload = {
    "bin_id": "BIN-01",
    "weight": 2.45,
    "fill_level": 75,
    "waste_type": "metal",
}

response = requests.post(
    "https://eco-loop-campus.vercel.app/api/waste-telemetry",
    json=payload,
    headers={"Accept": "application/json"},
    timeout=10,
)
response.raise_for_status()
print(response.json())
```

## Security

- Password recovery uses email OTP codes valid for 10 minutes.
- OTP requests are limited to 3 attempts per IP.
- Role-based access control for admins, supervisors and students.
- Strict validation on incoming telemetry.
