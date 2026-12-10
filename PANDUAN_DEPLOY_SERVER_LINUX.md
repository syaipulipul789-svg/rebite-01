# Panduan Menjalankan Rebite di Server Linux

Panduan ini menggunakan **Ubuntu 24.04**, **Nginx**, **PHP 8.3**, dan **MySQL** sebagai contoh. Proyek menggunakan Laravel 11 dan memerlukan PHP minimal 8.2. Nama paket atau lokasi PHP-FPM dapat berbeda pada distro lain.

## 1. Siapkan server dan domain

- Siapkan server Linux dan akses SSH.
- Arahkan DNS domain ke alamat IP server.
- Pastikan Anda dapat masuk ke server sebelum mengaktifkan firewall.

## 2. Pasang kebutuhan server

```bash
sudo apt update
sudo apt install -y nginx mysql-server git unzip curl composer \
  php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath
```

Proyek memakai Vite 7 untuk aset frontend. Jika ingin membangun aset di server, pasang Node.js 20.19+ atau 22.12+.

## 3. Buat database MySQL

Masuk ke MySQL:

```bash
sudo mysql
```

Buat database dan akun aplikasi khusus. Ganti password contoh dengan password kuat yang hanya Anda simpan di server:

```sql
CREATE DATABASE rebite CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rebite_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON rebite.* TO 'rebite_app'@'localhost';
EXIT;
```

## 4. Unggah kode proyek

Clone repositori ke server. Ganti URL repositori sesuai akses Git Anda:

```bash
sudo git clone <URL_REPOSITORY> /var/www/rebite-01
sudo chown -R "$USER":www-data /var/www/rebite-01
cd /var/www/rebite-01
```

## 5. Atur environment aplikasi

Salin template lalu edit konfigurasi:

```bash
cp .env.example .env
nano .env
```

Atur setidaknya nilai berikut:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rebite
DB_USERNAME=rebite_app
DB_PASSWORD=password-yang-anda-buat
```

Gunakan kredensial MySQL server ini, bukan kredensial database lokal. Jangan unggah `.env` ke Git atau membagikan password.

## 6. Pasang dependency dan siapkan aplikasi

```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm install
npm run build

php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan optimize
```

Jangan menjalankan `php artisan migrate:fresh` pada server karena perintah tersebut menghapus tabel dan data.

### Jika ingin memindahkan data lokal

Jika database lokal berisi data yang ingin dipakai di server, buat dump MySQL di komputer sumber:

```bash
mysqldump -u USER_LOKAL -p NAMA_DATABASE_LOKAL > rebite-backup.sql
chmod 600 rebite-backup.sql
scp rebite-backup.sql USER_SERVER@IP_SERVER:/tmp/
```

Di server, buat database kosong dan akun MySQL seperti pada langkah 3, lalu impor dump sebelum menjalankan migrasi:

```bash
mysql -u rebite_app -p rebite < /tmp/rebite-backup.sql
cd /var/www/rebite-01
php artisan migrate --force
rm /tmp/rebite-backup.sql
```

Dump dapat berisi data pelanggan. Jangan masukkan ke repositori Git atau lokasi publik; hapus setelah transfer selesai. Jangan impor dump ke database yang sudah berisi tabel aplikasi.

File `database/schema.sql` di proyek adalah skema **SQLite saja**, bukan dump MySQL dan tidak berisi data.

## 7. Atur izin folder aplikasi

```bash
sudo chown -R "$USER":www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

Jangan memberi izin `777` ke seluruh proyek.

## 8. Konfigurasikan Nginx

Buat konfigurasi situs:

```bash
sudo nano /etc/nginx/sites-available/rebite
```

Isi dan sesuaikan nama domain:

```nginx
server {
    listen 80;
    server_name domain-anda.com;
    root /var/www/rebite-01/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Aktifkan situs dan uji konfigurasi:

```bash
sudo ln -s /etc/nginx/sites-available/rebite /etc/nginx/sites-enabled/rebite
sudo nginx -t
sudo systemctl reload nginx
```

## 9. Aktifkan HTTPS

Pastikan DNS domain sudah mengarah ke server, lalu pasang sertifikat:

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d domain-anda.com
```

Jika memakai UFW, izinkan SSH dan trafik web sebelum mengaktifkannya agar akses SSH tidak terputus:

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

## 10. Verifikasi dan operasional

Buka `https://domain-anda.com`. Jika aplikasi bermasalah, periksa:

- Log Laravel: `storage/logs/laravel.log`
- Log Nginx: `/var/log/nginx/`
- Status PHP-FPM: `sudo systemctl status php8.3-fpm`

Jika aplikasi menggunakan antrean database, jalankan worker sebagai layanan terkelola (misalnya Supervisor atau systemd), bukan di terminal SSH yang dibiarkan terbuka. Jika aplikasi memakai Laravel Scheduler, tambahkan cron berikut dengan `crontab -e` untuk pengguna aplikasi:

```cron
* * * * * cd /var/www/rebite-01 && php artisan schedule:run >> /dev/null 2>&1
```

phpMyAdmin tidak diperlukan untuk menjalankan aplikasi. Jika memasangnya di server, batasi aksesnya—jangan membukanya ke publik tanpa perlindungan.
