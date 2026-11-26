# Running locally

Two processes, two terminals, both from the repository root.

## 1. AI backend (FastAPI, port 8001)

```bash
cd AI_backend
source .venv/bin/activate
uvicorn app.main:app --host 127.0.0.1 --port 8001 --reload --reload-dir app
```

First time only: `python3 -m venv .venv && pip install -r requirements.txt && cp .env.example .env`, then add your keys.
Keep `SAMPLE_RATE=24000` so it matches the browser client.

## 2. PHP workspace (port 9000)

```bash
PHP_CLI_SERVER_WORKERS=4 php -c web/php.ini -S 127.0.0.1:9000 -t web/public
```

Only `web/public` is served; includes, config and the SQLite database stay outside the web root.
Multiple workers are needed because emailing a PDF makes a request back to the same server.

## 3. Open it

<http://127.0.0.1:9000>

- Register the first account: it becomes admin automatically.
- Signing in lands on the intake dashboard.
- **Voice consultation** in the navigation opens the front desk (`/patients/select.php`); pick a patient to start a visit.

## Online consultation room (doctor and patient video call)

The doctor picks a patient, chooses **Online Consultation**, creates a meeting link, sends it, and admits the
patient. The AI assistant starts recording when they connect: the doctor's microphone and the patient's call audio
are transcribed separately, so each line is labelled by who actually said it. Stopping the recording ends the
meeting and produces the note.

Patients open the link on a separate server that serves only the join page, never sign-in or records:

```bash
php -c web/php.ini -S 127.0.0.1:9001 -t web/public web/guest-router.php
MEET_PUBLIC_URL=http://127.0.0.1:9001 PHP_CLI_SERVER_WORKERS=4 php -c web/php.ini -S 127.0.0.1:9000 -t web/public
```

(The second command replaces the one in step 2.)

- That address only works on the same computer. For a patient elsewhere, put an HTTPS tunnel or reverse proxy in
  front of **port 9001 only** and set `MEET_PUBLIC_URL` to its address. Browsers require HTTPS for the microphone.
- Some mobile and corporate networks block direct calls. Set `MEET_ICE_SERVERS` to a JSON list that includes a
  TURN relay for those.

## Demo data without API keys

```bash
php web/scripts/seed_demo.php        # on a fresh database
```

Sign in as `anita.sharma@example.com` / `demo1234`.

## URL map

| Area | Path |
|---|---|
| Sign in / register / sign out | `/auth/login.php`, `/auth/register.php`, `/auth/logout.php` |
| Front desk, patient timeline | `/patients/select.php`, `/patients/timeline.php?patient_id=` |
| Live consultation, printable record | `/consultation/workspace.php`, `/consultation/print.php?visit_id=` |
| AI intake calls | `/intake/dashboard.php`, `calls`, `call-monitor`, `call-review`, `queue`, `request-call`, `analytics` |
| Admin | `/admin/agent-config.php`, `/admin/telephony.php` |
| JSON endpoints | `/api/consultation/*`, `/api/intake/*`, `/api/admin/*` |
