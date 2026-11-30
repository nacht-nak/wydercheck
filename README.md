# Weather Check

- `frontend/`: React + Vite + TypeScript, deployed to **Vercel**
- `backend/`: Laravel 13 API, deployed to **Render** (Docker)
- Database: **Supabase** Postgres (stores every search; powers "Recent searches")
- Weather data: [Open-Meteo](https://open-meteo.com/) (free, no API key)

## API

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/api/weather?city=Paris, France&units=metric` | `units` = `metric` or `imperial` |
| GET | `/api/weather?lat=14.6&lon=120.98` | used by the 📍 button |
| GET | `/api/searches/recent` | last 8 distinct places searched |
| GET | `/up` | health check |

## Run locally

```sh
# terminal 1
cd backend
composer install
cp .env.example .env && php artisan key:generate   # skip if .env exists
php artisan migrate
php artisan serve                                 # http://127.0.0.1:8000

# terminal 2
cd frontend
npm install
npm run dev                                       # http://localhost:5173 (proxies /api to :8000)
```

Locally the backend uses SQLite. To point it at Supabase instead, set `DB_CONNECTION=pgsql`,
`DB_URL=...` and `DB_SSLMODE=require` in `backend/.env` (needs the `pdo_pgsql` PHP extension).

## Deploy

Push this folder to a GitHub repo first. Do the steps in this order.

### 1. Supabase (database)

1. Create a project at supabase.com.
2. Click **Connect** and copy the **Session pooler** connection string (port 5432). Replace
   `[YOUR-PASSWORD]` with your database password.
   Use the session pooler, not "Direct connection": the direct host is IPv6-only and Render can't reach it.

Tables are created automatically: the backend runs `php artisan migrate --force` every time it starts.

### 2. Render (backend)

1. Render dashboard → **New → Blueprint** → pick the repo. It reads `render.yaml`.
2. Fill in the secret values when asked:
   - `DB_URL`: the Supabase session pooler string from step 1
   - `APP_KEY`: output of `php artisan key:generate --show`
   - `CORS_ALLOWED_ORIGINS`: leave as `*` for now; set it to your Vercel URL after step 3
3. Deploy. Check `https://<your-service>.onrender.com/up` and `/api/weather?city=London`.

The free plan sleeps after 15 minutes idle. The first request after that takes 30–60 s; the frontend shows a "waking up" message.

### 3. Vercel (frontend)

1. Vercel → **Add New → Project** → import the repo.
2. Set **Root Directory** to `frontend` (framework is detected as Vite).
3. Add the environment variable `VITE_API_URL` = `https://<your-service>.onrender.com` (no trailing slash).
4. Deploy. If you change `VITE_API_URL` later, redeploy: Vite bakes it in at build time.

### 4. Lock down CORS

In Render, set `CORS_ALLOWED_ORIGINS=https://<your-app>.vercel.app`. To also allow preview deployments, set
`CORS_ALLOWED_ORIGIN_PATTERN=#^https://<your-app>-.*\.vercel\.app$#`.
