# ClassGo con Docker (desarrollo local)

Requisitos: Docker Desktop / Docker Engine con Compose v2.24+. No necesitas PHP, Composer ni Node en tu máquina.

## Servicios
| Servicio | Descripción | Puerto host |
|---|---|---|
| `app` | PHP 8.3 + Apache | 8080 |
| `queue` | `php artisan queue:work` | – |
| `scheduler` | `php artisan schedule:work` | – |
| `mysql` | MySQL 8.0 | 3308 |
| `phpmyadmin` | phpMyAdmin | 8085 |
| `node` | Build de Vite (perfil `assets`, bajo demanda) | – |

## Primer arranque
1. Clona el repo y coloca el archivo `.env` de Laravel en la raíz (no está versionado; pídelo al equipo).
   `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` los sobreescribe Compose, no hace falta editarlos.
2. Levanta todo (el primer arranque ejecuta `composer install`, tarda unos minutos):
   ```bash
   docker compose up -d --build
   docker compose logs -f app
   ```
3. Compila los assets (una vez, o tras cambios de front):
   ```bash
   docker compose run --rm node
   ```
4. Pasos manuales (nada se ejecuta automáticamente):
   ```bash
   docker compose exec app php artisan key:generate   # solo si APP_KEY está vacío
   docker compose exec app php artisan migrate        # o importa un dump en phpMyAdmin
   docker compose exec app php artisan storage:link
   ```
5. Abre http://localhost:8080 (phpMyAdmin: http://localhost:8085).

## Comandos útiles
```bash
docker compose ps                              # estado y healthchecks
docker compose logs -f queue scheduler         # logs de worker y scheduler
docker compose exec app php artisan <comando>
docker compose exec app composer install       # tras cambiar composer.json/lock
docker compose restart queue                   # tras cambiar código de jobs
docker compose down                            # detiene (conserva datos)
docker compose down -v                         # detiene y BORRA BD, vendor y storage
```

## Pruebas rápidas
```bash
docker compose ps                              # app y mysql: healthy
curl -I http://localhost:8080
docker compose exec mysql mysqladmin ping -uroot -proot
docker compose exec app php artisan about
docker compose exec scheduler php artisan schedule:list
```

## Notas
- `vendor/`, `node_modules/` y `storage/` viven en volúmenes nombrados (rápidos y persistentes); los del host no se usan.
- Puertos, credenciales y UID/GID se cambian con variables (ver `.env.docker.example`).
- En Linux, si tu UID no es 1000: `UID=$(id -u) GID=$(id -g) docker compose up -d --build`.
