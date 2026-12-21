# ClassGo con Docker (desarrollo y QA local aislado)

Requisitos: Docker Engine con Compose v2.24+. No necesitas PHP, Composer ni Node en tu máquina.

## Servicios
| Servicio | Descripción | Puerto host |
|---|---|---|
| `app` | PHP 8.3 + Apache (escucha en `0.0.0.0` para emulador/móvil) | `8080` |
| `queue` | `php artisan queue:work` | – |
| `scheduler` | `php artisan schedule:work` | – |
| `mailpit` | Servidor SMTP + bandeja web (atrapa el 100% de correos locales) | `8025` (UI) / `1025` (SMTP) |
| `mysql` | MySQL 8.0 | `3308` |
| `phpmyadmin` | phpMyAdmin | `8085` |
| `node` | Build de Vite (perfil `assets`, bajo demanda) | – |

## Primer arranque (entorno seguro)
1. Asegúrate de tener `.env` en la raíz y `storage/app/google/classgofirebase.json` (se monta en solo lectura dentro del contenedor).
   `DB_*`, `MAIL_*` (hacia **Mailpit**), `APP_ENV=local` y `FCM_ANDROID_CHANNEL_ID=classgo_alerts_v2` se sobreescriben automáticamente desde Compose.
2. Levanta los servicios:
   ```bash
   docker compose up -d --build
   docker compose logs -f app
   ```
3. Compila los assets (una vez, o tras cambios de front):
   ```bash
   docker compose run --rm node
   ```
4. Enlace de storage:
   ```bash
   docker compose exec app php artisan storage:link
   ```
5. **Importar el dump SQL y sanitizarlo inmediatamente** (conserva catálogos reales, borra tokens FCM/Google reales, anonimiza usuarios y crea 5 cuentas QA):
   ```bash
   docker compose exec -T mysql mysql -uclassgo -psecret classgo < ~/Downloads/RESPALDO_PARA_USB/02_BASES_DE_DATOS/dumps_locales_2026-12-03/mysql_classgo.sql
   docker compose exec app php artisan local:prepare-test-db --force
   ```
   Cuentas QA creadas (password: `ClassGoTest123!`):
   - `admin@classgo.test` (Admin)
   - `tutor1@classgo.test` / `tutor2@classgo.test` (Tutores verificados con materias y horarios)
   - `estudiante1@classgo.test` / `estudiante2@classgo.test` (Estudiantes con términos aceptados)

## Accesos locales
- **Web:** http://localhost:8080
- **Mailpit (todos los correos de prueba):** http://localhost:8025
- **phpMyAdmin:** http://localhost:8085

## Conectar la App Móvil (`ClassGoMobil`) al Docker local
La app apunta a producción por defecto (`https://classgoapp.com/api`). Para probar contra tu Docker local sin tocar código ni arriesgar producción, usa `--dart-define`:

- **Emulador Android:**
  ```bash
  cd ~/Projects/ClassGo/ClassGoMobil
  fvm flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8080/api
  ```
- **Teléfono físico por USB (recomendado, sin configurar firewall):**
  ```bash
  adb reverse tcp:8080 tcp:8080
  cd ~/Projects/ClassGo/ClassGoMobil
  fvm flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8080/api
  ```
- **Teléfono físico por Wi-Fi (usando la IP LAN de tu PC):**
  ```bash
  fvm flutter run --dart-define=API_BASE_URL=http://<TU_IP_LAN>:8080/api
  ```

## Correr pruebas automatizadas (PHPUnit en BD en memoria)
```bash
docker compose exec app php artisan test
```

## Comandos útiles
```bash
docker compose ps                              # estado y healthchecks
docker compose logs -f queue scheduler         # logs de worker y scheduler
docker compose exec app php artisan optimize:clear
docker compose down                            # detiene (conserva datos)
docker compose down -v                         # detiene y BORRA BD, vendor y storage
```
