# Momentile

Momentile 是一個手機友善的照片分享社群。你可以發貼文、追蹤朋友，並決定誰能看到你的內容。專案使用 Laravel、Vue 和 MySQL，第一版需求見 [MVP.md](MVP.md)。

## 本機啟動

需要啟動 Docker Desktop，並使用 Docker Compose。首次啟動時，在專案根目錄執行：

```powershell
Copy-Item .env.example .env
docker compose build app
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm node npm ci
docker compose run --rm node npm run build
docker compose up -d --wait
docker compose exec app php artisan migrate
```

開啟 [Momentile](http://localhost:8000)，即可註冊或登入。

完成 Email 驗證後可建立貼文。每篇可附 0～10 張照片，接受每張 5 MB 以內的 JPEG、PNG 和 WebP。照片存放於本機私有磁碟，讀取時會檢查貼文權限。

若本機 8000 埠已被占用，可在 `.env` 設定 `APP_PORT` 並同步更新 `APP_URL` 的埠號。MySQL 只對 Compose 內部網路開放。

修改 Vue 後，執行 `docker compose run --rm node npm run build` 更新網頁資源。用 `docker compose down` 停止本機服務，MySQL 資料會保留在 Docker volume。

## 本機 Email

本機預設使用 `MAIL_MAILER=log`。註冊或申請重設密碼後，可在 `storage/logs/laravel.log` 查看驗證與重設連結。使用實際信箱收信時，請在本機或試用環境的 `.env` 設定 SMTP，並將 `APP_URL` 設為瀏覽器實際使用的網址。

## 測試

```powershell
docker compose run --rm --no-deps app php artisan test
```
