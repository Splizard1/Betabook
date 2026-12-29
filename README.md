# BetaBook

BetaBook helps indoor climbers find a gym, identify a climb on a wall map and share *beta* — advice on how to complete the moves. Climbers can ask for help with a photo or video, record attempts privately and opt into gym leaderboards.

## Architecture

**PHP 8.5 · Laravel 13 · MySQL 8.4 · Inertia.js 3 · Vue 3 · Tailwind CSS 4 · Vite 8**

- **Community feed** — Laravel serves [cursor-paginated posts](app/Http/Controllers/PublicFeedController.php) through Inertia. Vue handles interactions such as comments and likes through JSON endpoints authenticated with Sanctum.
- **Gym discovery** — Laravel injects a [Postcodes.io client](app/Services/PostcodesIoClient.php) through the [PostcodeLookup interface](app/Services/PostcodeLookup.php). Coordinates from UK postcodes let BetaBook rank nearby gyms by distance.
- **Climb mapping** — The [Vue layout editor](resources/js/components/GymLayout.vue) supports multiple floors and climb markers. Retiring a climb preserves its ascent history.
- **Ownership** — [Gym request reviews](app/Services/ReviewGymRequest.php) use database transactions and row locks to apply approvals and ownership transfers consistently. See [role permissions](docs/permissions.md).
- **Media** — [FFprobe](app/Services/VideoInspector.php) checks video duration. [FFmpeg](app/Services/VideoPlayback.php) converts HDR uploads for SDR playback.

## Run locally

Use Docker with Compose v2 and Bash. On Windows, clone into the WSL2 Linux filesystem (for example, `~/projects/Betabook`) for faster file access. Run these commands from a fresh clone.

```bash
cp .env.example .env
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD:/app" -w /app composer:2 \
  install --ignore-platform-reqs --no-interaction --no-scripts
./vendor/bin/sail up -d --wait
./vendor/bin/sail composer install --no-interaction
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan storage:link
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

Open [BetaBook](http://localhost:8000). [Mailpit](http://localhost:8025) captures local verification emails.

## Try the demo

All three seeded accounts use the local password `password`.

| Role | Email | What to try |
| --- | --- | --- |
| Climber | `frodo@example.com` | Review the climb log and record an ascent. |
| Moderator | `legolas@example.com` | Review a gym request submitted by a climber. |
| Admin | `aragorn@example.com` | Edit a gym layout and place a climb marker. |

Run `./vendor/bin/sail artisan test` for the PHPUnit suite using in-memory SQLite. Use `./vendor/bin/sail npm run dev` for hot reload and `./vendor/bin/sail stop` to stop the stack.

[HTTP request examples](docs/api.http)
