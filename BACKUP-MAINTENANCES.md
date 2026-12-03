# Sao lưu / phục hồi thư mục Maintenance (qua terminal)

Thư mục được sao lưu: `storage/private_uploads/maintenances` (báo cáo dịch vụ, hình ảnh sự cố).
Nơi lưu bản sao: cùng disk `backup` với backup chính, nhưng ở thư mục riêng
`storage/app/maintenances/` (local) — tên file dạng `snipe-it-maintenances-YYYY-MM-DD-HH-mm-ss.zip`.

> Tất cả lệnh chạy ở thư mục dự án và bằng user `www-data`:
> `cd /var/www/html/snipeit`

---

## 1. Tạo bản sao lưu

```bash
# Sao lưu ngay (mặc định giữ 8 bản gần nhất)
sudo -u www-data php artisan snipeit:backup-maintenances

# Giữ số bản khác (ví dụ 12)
sudo -u www-data php artisan snipeit:backup-maintenances --keep=12
```

> Chạy tự động: hệ thống đã đặt lịch **hằng tuần, Chủ nhật 01:30** (cần Laravel scheduler/cron bật).

## 2. Xem danh sách bản sao lưu

```bash
ls -lh storage/app/maintenances/
```

## 3. Phục hồi

**Phục hồi sẽ GHI ĐÈ các file trùng tên trong `storage/private_uploads/maintenances`.**

```bash
# Phục hồi bản mới nhất (có hỏi xác nhận)
sudo -u www-data php artisan snipeit:restore-maintenances

# Phục hồi một bản cụ thể
sudo -u www-data php artisan snipeit:restore-maintenances --file=snipe-it-maintenances-2026-12-03-09-40-00.zip

# Không hỏi xác nhận (cho script)
sudo -u www-data php artisan snipeit:restore-maintenances --force
```

> Lệnh restore chỉ bung các file nằm trong thư mục maintenances; mọi mục khác trong zip đều bị bỏ qua.

## 4. Tải một bản sao lưu về (để copy đi nơi khác)

```bash
# File nằm sẵn ở:
ls storage/app/maintenances/
# copy ra chỗ khác, ví dụ:
cp storage/app/maintenances/snipe-it-maintenances-*.zip /tmp/
```

(Hoặc dùng giao diện: **Báo cáo sự cố → Sao lưu Maintenance** để Tải về / Phục hồi bằng nút bấm — chỉ superadmin.)

---

## Phục hồi thủ công (không qua artisan)

Nếu cần bung bằng tay:

```bash
cd /var/www/html/snipeit
sudo -u www-data unzip -o storage/app/maintenances/snipe-it-maintenances-XXXX.zip -d .
sudo chown -R www-data:www-data storage/private_uploads/maintenances
```

(Đường dẫn trong zip tương đối theo gốc dự án nên bung vào `.` là đúng vị trí.)

---

## Sau khi deploy code mới

```bash
cd /var/www/html/snipeit
git pull
sudo -u www-data php artisan optimize:clear
```

## Nếu gặp lỗi "Permission denied" khi tạo backup

Thường do thư mục `storage` bị sai quyền (chạy artisan bằng user khác). Sửa:

```bash
cd /var/www/html/snipeit
sudo mkdir -p storage/app/backup-temp storage/app/maintenances
sudo chown -R www-data:www-data storage
sudo find storage -type d -exec chmod 775 {} \;
sudo find storage -type f -exec chmod 664 {} \;
```

---

## Ghi chú

- Backup **chính** (`snipeit:backup`) đã loại thư mục maintenances ra (biến `.env`
  `BACKUP_SEPARATE_MAINTENANCES=true`, mặc định bật). Đặt `=false` để gộp lại như cũ.
- Backup maintenances dùng chung disk `backup`, nên nếu `.env` trỏ `BACKUP_FILESYSTEM_DRIVER=s3`
  thì bản maintenances cũng tự lên S3, không cần chỉnh gì thêm.
