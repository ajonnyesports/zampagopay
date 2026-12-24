AJonny Pay setup
1. PHP 8.0+ with pdo_sqlite, openssl, curl. HTTPS zaruri.
2. Saari files hosting par upload karo. data/ folder writable ho.
3. config.php me BASE_URL aur APP_KEY badlo.
4. Gmail: 2-Step Verification on karo, App Password banao. FamPay ke mail isi Gmail par aane chahiye.
5. Register -> Settings -> Rs 1 ka test payment.
Note: Nginx par data/ ko block karo:  location ^~ /ajonnypay/data/ { deny all; }
Hosting outgoing port 993 allow karni chahiye.

Cron (har minute): php /path/to/ajonnypay/cron.php  (ya dashboard wala Cron URL)
Paytm Business: Settings me Paytm merchant UPI ID + MID bharo.
Purana data: purane data/app.sqlite aur config.php ko rakhein.

Firebase (cloud copy):
1. Firebase console -> Realtime Database banao. Rules: {"rules":{".read":false,".write":false}}
2. Project settings -> Service accounts -> Generate new private key. File ta data/firebase-key.json naam e rakho.
3. config.php me: const FIREBASE_URL = 'https://xxxx.firebaseio.com';
4. Purono data: php firebase.php push
