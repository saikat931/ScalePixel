# ScalePixel License Server (Standalone Deployment)

Deploy this `license-server/` folder as its own web service (for example `https://license.yourdomain.com`) or run it co-hosted under `/license-server` on the same server.

## Environment Variables (Production)

Set these variables on your **License Server** host:
- `LICENSE_SERVER_SHARED_SECRET`: Random 64-char hex secret shared with ScalePixel (`SCALEPIXEL_LICENSE_SECRET`).
- `PAYMENT_WEBHOOK_SECRET`: Webhook HMAC secret from Stripe / Razorpay (`X-Payment-Signature`).
- `ALLOWED_REDIRECT_HOSTS`: Comma-separated allowed ScalePixel return hosts, e.g. `scalepixel.onrender.com,app.yourdomain.com`.
- `LICENSE_ADMIN_HASH`: Bcrypt hash for `admin.php` (`php -r "echo password_hash('your-pass', PASSWORD_DEFAULT);"`).
- `ALLOW_TEST_CHECKOUT`: Set `false` in production once live payment gateway is connected.
- `DATABASE_URL` *(optional)*: PostgreSQL connection URI (`postgres://user:pass@host:5432/db`). If omitted, uses SQLite at `storage/licenses.db` (mount a persistent disk at `/var/www/html/storage` on Render/Docker).
- `LICENSE_PRIVATE_KEY_PEM` & `LICENSE_PUBLIC_KEY_PEM` *(optional)*: Persistent ES256 ECDSA keypair PEMs.

Set these variables on your **ScalePixel App** (`scalepixel.onrender.com`):
- `SCALEPIXEL_LICENSE_SERVER_URL`: `https://license.yourdomain.com`
- `SCALEPIXEL_LICENSE_SECRET`: Must match `LICENSE_SERVER_SHARED_SECRET`.
- `SCALEPIXEL_APP_URL`: `https://scalepixel.onrender.com`
- `SCALEPIXEL_REQUIRE_LICENSE`: `true` (optional strict mode requiring a valid license on all API calls).
