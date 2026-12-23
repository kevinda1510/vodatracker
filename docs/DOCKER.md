# Menjalankan VODA Content Tracker dengan Docker

Setup Docker ini menjalankan seluruh stack dalam container terpisah sehingga **queue worker** dan **scheduler** otomatis hidup tanpa perlu membuka 3 terminal:

- **`app` (`voda-app`)**: PHP 8.4 + Apache + `yt-dlp` + `ffmpeg` di `http://localhost:8000`
- **`queue` (`voda-queue`)**: `php artisan queue:work database --sleep=3 --tries=3 --timeout=150`
- **`scheduler` (`voda-scheduler`)**: `php artisan schedule:work`
- **`db` (`voda-db`)**: MySQL 8.0 di port host **`3307`** (agar tidak bentrok dengan MySQL Laragon di `3306`)

> File `.env` Laragon dan `database/database.sqlite` tidak diubah.

## Cara Menjalankan

```powershell
cd C:\laragon\www\vodatracker\proyek-temp

# 1. Build dan jalankan semua container
docker compose up -d --build

# 2. Jalankan migration (aditif, bukan migrate:fresh)
docker compose exec app php artisan migrate

# 3. Verifikasi yt-dlp di dalam container
docker compose exec app php artisan content:check-ytdlp

# 4. Cek status container & log
docker compose ps
docker compose logs -f queue scheduler
```

> Untuk mengganti password default MySQL Docker, tambahkan variabel dari `.env.docker.example` ke `.env` (dengan password acak yang kuat) sebelum menjalankan `docker compose up -d --build` pertama kali.

## Menghentikan Container

```powershell
# Berhenti tanpa menghapus data database Docker
docker compose down
```

Jangan tambahkan `-v` jika ingin menyimpan data database di volume `voda_mysql_data`.
