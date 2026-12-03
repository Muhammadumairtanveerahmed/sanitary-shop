# Sanitary Shop — Linode (Ubuntu VPS) par deploy karne ke steps

Ye guide aap ke Linode server `ubuntu-ap-south` (IP: `139.162.28.164`, Singapore, Linode 2 GB, Running) ke liye hai.

## Kya chahiye

- Linode server par SSH access (root ya sudo user)
- Project zip: `Sanitary-Shop-Management-System-PHP.zip` (ye wali zip, jis mein `deploy/` folder bhi hai)
- Domain (optional — shuru mein IP se bhi chal jayega)

## Steps

### 1. Zip server par bhejein (apne computer se)

```bash
scp Sanitary-Shop-Management-System-PHP.zip root@139.162.28.164:/root/
```

Agar `root` se login nahi hota to apne sudo user ka naam likhein, jaise `scp ... umair@139.162.28.164:/home/umair/`

### 2. Server par login karein

```bash
ssh root@139.162.28.164
```

### 3. Setup script chalao

```bash
cd /root   # (ya jis folder mein zip bheji thi)
unzip -o Sanitary-Shop-Management-System-PHP.zip
cd sanitary-shop-web/deploy
nano ubuntu-setup.sh
```

Script ke upar wali 3 values badlein:

- `APP_DB_PASS` — MySQL ke liye ek mazboot password
- `DOMAIN_OR_IP` — agar domain hai to wo, warna `139.162.28.164` rehne dein
- `ADMIN_PASSWORD` — pehla admin password (default `admin12345`)

Phir chalao:

```bash
sudo bash ubuntu-setup.sh
```

Ye script PHP, MySQL aur Nginx install karega, database banayega, schema import karega, aur Nginx configure karega.

### 4. Browser mein kholein

```
http://139.162.28.164/
```

Login: username `admin`, password jo `ADMIN_PASSWORD` mein likha tha. Pehli dafa password change karna lazmi hai.

## Domain + SSL (baad mein, optional)

1. Apne domain ke DNS mein A record banayein jo `139.162.28.164` par point kare.
2. Script mein `DOMAIN_OR_IP` ko domain se badal kar dobara chalao, ya Nginx file mein `server_name` badlein.
3. SSL ke liye server par:
   ```bash
   sudo apt install -y certbot python3-certbot-nginx
   sudo certbot --nginx -d aapka-domain.com
   ```

## Agar kuch garbar ho

- Nginx test: `sudo nginx -t`
- PHP errors: `sudo tail -50 /var/log/nginx/error.log`
- App ka data folder: `/var/www/sanitary/storage` (SQLite fallback file yahin banta hai)
- MySQL check: `sudo mysql -e "SHOW DATABASES;"` — `sanitary_shop` nazar aana chahiye

## Zaroori baat

- `storage/config.local.php` mein database password hai — ye file kabhi GitHub par public repo mein na dalain.
- Default admin password pehle login par change kar lein.
