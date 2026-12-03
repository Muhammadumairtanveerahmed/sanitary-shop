# Sanitary Shop — Linode (Ubuntu VPS) par deploy karne ke steps

Ye guide aap ke Linode server `ubuntu-ap-south` (IP: `139.162.28.164`, Singapore, Linode 2 GB, Running) ke liye hai.

## Kya chahiye

- Linode server par SSH access (root ya sudo user)
- Project zip: `Sanitary-Shop-Management-System-PHP.zip` (ye wali zip, jis mein `deploy/` folder bhi hai)
- Offline / Service Worker ke liye **domain + HTTPS zaroori hai** (neeche "Domain + HTTPS" dekhein) — plain HTTP IP par site chalegi, lekin offline kaam nahi karega.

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

**Zaroori — kaunsi zip lagi?** Script shuru mein hi zip ki **size + sha256 + date** print karta hai. Agar deploy folder mein purani zip pari ho to script **nayi wali** (jo baad mein upload hui) use karta hai — `/root` aur current folder mein se nayi wali chun kar. Phir bhi print ki hui size ko apni zip ki size se mila lein (nayi zip ki size har dafa batayi jati hai).

### 4. Browser mein kholein

IP-only deploy ho to:

```
http://139.162.28.164/
```

Domain + HTTPS deploy ho to:

```
https://aapka-subdomain.duckdns.org/
```

Login: username `admin`, password jo `ADMIN_PASSWORD` mein likha tha. Pehli dafa password change karna lazmi hai.

## Domain + HTTPS (DuckDNS) — offline ke liye LAZMI

Service Worker sirf **HTTPS ya localhost** par chalta hai. Plain HTTP IP (`http://139.162.28.164/`) par browser SW register hi nahi karta — is liye offline wahan kabhi kaam nahi karega. Free domain + free HTTPS is tarah:

### 1. DuckDNS par subdomain banayein (free, 2 minute)

1. Browser mein kholein: **https://www.duckdns.org** — GitHub ya Google se sign in karein.
2. **Sub domains** wale box mein ek naam likhein, jaise `sanitaryshop` — poora domain banega: `sanitaryshop.duckdns.org`
3. **add domain** dabayein.
4. Uske neeche IP wale box mein apne server ka IP likhein: `139.162.28.164` — phir **update ip** dabayein.
5. 1-2 minute ruk kar check karein — apne computer par PowerShell mein ye chalao:
   ```powershell
   nslookup sanitaryshop.duckdns.org
   ```
   Jawab mein `139.162.28.164` aana chahiye. (Apna subdomain naam badal kar likhein.)

### 2. Server par DOMAIN ke saath script chalao

```bash
ssh root@139.162.28.164
cd /root
unzip -o Sanitary-Shop-Management-System-PHP.zip
cd sanitary-shop-web/deploy
DOMAIN=sanitaryshop.duckdns.org sudo -E bash ubuntu-setup.sh
```

(`-E` zaroori hai, warna sudo `DOMAIN` bhool jata hai. Apna subdomain naam likhein.)

Script khud hi karega:
- Nginx mein `server_name` domain par set karega
- Certbot install karega aur **free Let's Encrypt certificate** lega (pehli dafa)
- HTTP se HTTPS par redirect laga dega
- Certificate pehle se ho to dobara nahi lega — purana safe rehta hai

Aakhir mein kholein: **`https://sanitaryshop.duckdns.org/`**

### 3. Offline test (sirf https domain par)

1. `https://sanitaryshop.duckdns.org/` kholo, login karo
2. **Ctrl+Shift+R** dabao (naya code load ho), 10 second ruko
3. Net OFF karo → Products / POS kholo → naya product add karo, POS par sale karo → **"Offline — saved locally"** aana chahiye, badge par **"Pending sync"** dikhega
4. Net ON karo → badge **"Synced"** ho jana chahiye

**Yaad rakhein:** `http://139.162.28.164/` par offline kabhi nahi chalega — ye browser ki pabandi hai, app ki kharabi nahi. Hamesha `https://` domain wala link use karein.

## Agar kuch garbar ho

- Nginx test: `sudo nginx -t`
- PHP errors: `sudo tail -50 /var/log/nginx/error.log`
- App ka data folder: `/var/www/sanitary/storage` (SQLite fallback file yahin banta hai)
- MySQL check: `sudo mysql -e "SHOW DATABASES;"` — `sanitary_shop` nazar aana chahiye
- Domain DNS check: `nslookup aapka-subdomain.duckdns.org` — `139.162.28.164` aana chahiye
- Certificate dobara lena ho to: `sudo certbot --nginx -d aapka-subdomain.duckdns.org --non-interactive --agree-tos --register-unsafely-without-email --redirect`
- Service Worker check: browser mein site kholo, **F12 → Console** — `[SW] registered, scope: https://aapka-domain/` nazar aana chahiye. Agar `registration failed` ya kuch nahi aaye to aap HTTP IP par hain — https domain use karein.

## Zaroori baat

- `storage/config.local.php` mein database password hai — ye file kabhi GitHub par public repo mein na dalain.
- Default admin password pehle login par change kar lein.
- **Database password (`APP_DB_PASS`) deploy ke baad na badlein** — script har deploy par config dobara likhta hai, is liye password tab hi badlein jab dobara deploy karna ho, aur dono jagah (MySQL + script) ek jaisa rakhein.
