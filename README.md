# TransSpeed - Hệ thống đặt vé xe khách

Dự án demo đặt vé xe khách bằng PHP thuần, MySQL, Bootstrap, Docker và XAMPP.

## Chạy nhanh bằng XAMPP trên máy khác

Mục này dùng khi copy/pull dự án sang một máy Windows khác và muốn chạy bằng XAMPP. Không cần cài PHP riêng vì XAMPP đã có sẵn Apache, PHP, MySQL/MariaDB và phpMyAdmin.

Script `scripts/setup-xampp.ps1` sẽ tự cấu hình giúp:

| Dịch vụ | Cổng dùng |
| --- | --- |
| Website/Apache | 8089 |
| Database/MySQL | 3310 |
| phpMyAdmin | http://localhost:8089/phpmyadmin |

### 1. Tải và cài XAMPP

Kiểm tra máy 64-bit hay 32-bit bằng PowerShell:

```powershell
[Environment]::Is64BitOperatingSystem
```

- Nếu kết quả là `True`: tải XAMPP Windows tại `https://www.apachefriends.org/download.html`, chọn bản PHP 8.0 trở lên.
- Nếu kết quả là `False`: dùng WampServer 32-bit tại `https://www.wampserver.com/version/32bits/` hoặc XAMPP archive tại `https://sourceforge.net/projects/xampp/files/XAMPP%20Windows/`, vẫn phải chọn bản PHP 8.0 trở lên.

Cài XAMPP vào thư mục mặc định:

```text
C:\xampp
```

### 2. Tải source code

Nếu máy có Git:

```bash
git clone <repo-url>
cd ltw-bt3
```

Nếu không có Git, vào GitHub của dự án và chọn:

```text
Code -> Download ZIP
```

Sau đó giải nén source code.

### 3. Chạy cấu hình tự động trong VS Code Terminal

Mở dự án bằng VS Code, mở Terminal và chạy:

```powershell
.\scripts\setup-xampp.bat
```

Nếu Windows hiện hộp thoại xin quyền Administrator thì bấm **Yes**. Lệnh này sẽ tự cấu hình XAMPP, tạo `.env`, đổi cổng tránh conflict và tạo VirtualHost `transspeed.local`.

Sau khi chạy xong, mở XAMPP Control Panel, Stop rồi Start lại `Apache` và `MySQL`.

Nếu XAMPP hiển thị `Apache` màu xanh với port `8089` và `MySQL` màu xanh với port `3310` thì đã chạy đúng. Một vài dòng cảnh báo màu đỏ cũ trong khung log có thể bỏ qua nếu trạng thái cuối cùng là `running`.

### 4. Import database tự động

Khi `MySQL` đã Start, quay lại VS Code Terminal và chạy tiếp:

```powershell
.\scripts\import-db-xampp.bat
```

Nếu script hỏi mật khẩu root MySQL:

- Nếu MySQL không có mật khẩu: bấm Enter.
- Nếu MySQL có mật khẩu: nhập đúng mật khẩu root rồi bấm Enter.

Lệnh này sẽ reset database `busticket`, import lại `database.sql`, cập nhật `DB_PASS` trong file `.env` và ghi mật khẩu root vào cấu hình phpMyAdmin nếu bạn có nhập mật khẩu.

Lưu ý: bước import sẽ xóa database `busticket` cũ rồi tạo lại dữ liệu mẫu, nên chỉ dùng cho cài đặt/demo hoặc khi muốn reset dữ liệu.

Muốn kiểm tra database thì mở:

```text
http://localhost:8089/phpmyadmin
```

phpMyAdmin được cấu hình tự đăng nhập bằng user `root`. Nếu bạn đổi mật khẩu root MySQL, hãy chạy lại `.\scripts\import-db-xampp.bat` và nhập mật khẩu mới để script cập nhật lại cấu hình.

### 5. Mở website

Trang khách hàng:

```text
http://transspeed.local:8089
```

Trang admin:

```text
http://transspeed.local:8089/admin/dashboard.php
```

Tài khoản admin:

```text
username: admin
password: admin123
```

Không mở bằng `http://localhost/ltw-bt3` vì dự án dùng nhiều đường dẫn bắt đầu bằng `/`, dễ lỗi CSS, link và redirect.

## Chạy nhanh bằng Docker

Cách này phù hợp với máy Windows 10/11 64-bit đã cài Docker Desktop.

### Cần cài gì?

- Git
- Docker Desktop

Không cần cài riêng PHP, Apache, MySQL, XAMPP hay WAMP. Docker sẽ tự tạo môi trường PHP + Apache + MySQL đúng theo cấu hình của dự án.

### Cài Docker Desktop

Tải Docker Desktop tại:

```text
https://www.docker.com/products/docker-desktop/
```

Sau khi cài xong, mở Docker Desktop và kiểm tra:

```bash
docker --version
docker compose version
```

Nếu Docker báo lỗi liên quan WSL trên Windows, mở PowerShell bằng quyền Administrator và chạy:

```bash
wsl --update
```

Sau đó restart máy và mở lại Docker Desktop.

### Chạy dự án

```bash
git clone <repo-url>
cd ltw-bt3
docker compose up -d --build
```

Mở trình duyệt:

```text
Frontend:   http://localhost:8088
Admin:      http://localhost:8088/admin/dashboard.php
phpMyAdmin: http://localhost:8081
```

Tài khoản admin:

```text
username: admin
password: admin123
```

Lần đầu chạy, MySQL sẽ tự tạo database `busticket` và import dữ liệu mẫu từ `database.sql`.

### Lệnh Docker hay dùng

Dừng container:

```bash
docker compose down
```

Xem log:

```bash
docker compose logs -f app
```

Reset database về dữ liệu mẫu:

```bash
docker compose down -v
docker compose up -d --build
```

Lưu ý: lệnh `down -v` sẽ xóa volume database Docker hiện tại.

### Cổng Docker mặc định

| Dịch vụ | Cổng trên máy | Ghi chú |
| --- | --- | --- |
| PHP/Apache | 8088 | Website chính |
| phpMyAdmin | 8081 | Quản lý database |
| MySQL | 3307 | Tránh trùng với MySQL/XAMPP local cổng 3306 |

Thông tin database trong Docker:

```text
Host trong container: db
Host từ máy tính:     localhost
Port từ máy tính:     3307
Database:             busticket
User:                 busticket
Password:             busticket123
Root password:        root123
```

## Máy Windows 32-bit

Windows 32-bit không chạy được Docker Desktop hiện đại. Khi đó hãy dùng WampServer 32-bit hoặc XAMPP 32-bit trong archive.

Lưu ý quan trọng: dự án cần PHP 8.0 trở lên. Không dùng bản WampServer/XAMPP quá cũ chỉ có PHP 5.x hoặc PHP 7.x.

Link WampServer 32-bit:

```text
https://www.wampserver.com/version/32bits/
```

Link archive XAMPP Windows:

```text
https://sourceforge.net/projects/xampp/files/XAMPP%20Windows/
```

Sau khi cài được XAMPP/WampServer có PHP 8.0 trở lên, làm theo mục **Chạy nhanh bằng XAMPP trên máy khác** ở đầu file.

## Chức năng chính

- Khách hàng tìm chuyến, chọn ghế, nhập thông tin và đặt vé.
- Admin đăng nhập, xem dashboard và quản lý chuyến xe.
- Admin xem đơn hàng, duyệt đơn, xác nhận thu tiền, hủy đơn và in vé.
- Admin quản lý bến xe, điểm đi và điểm đến.

## Cấu trúc dự án

```text
ltw-bt3/
|-- admin/                 # Màn hình quản trị
|   |-- locations/         # Quản lý bến xe
|   |-- orders/            # Quản lý đơn hàng
|   |-- trips/             # Quản lý chuyến xe
|   |-- auth_check.php
|   |-- dashboard.php
|   |-- layout.php
|   `-- access_denied.php
|-- docker/                # Cấu hình Docker/Apache/PHP
|-- scripts/               # Script hỗ trợ cấu hình XAMPP
|-- assets/                # CSS và tài nguyên tĩnh
|-- booking.php            # Chọn ghế
|-- checkout.php           # Nhập thông tin đặt vé
|-- process_booking.php    # Xử lý tạo đơn
|-- result.php             # Kết quả/vé điện tử
|-- search.php             # Tìm chuyến
|-- index.php              # Trang chủ
|-- login.php
|-- login_process.php
|-- logout.php
|-- db.php
|-- database.sql
`-- docker-compose.yml
```

## Luồng chạy nhanh

1. Mở trang chủ và tìm chuyến.
2. Chọn chuyến, chọn ghế, nhập thông tin khách hàng.
3. Đặt vé và xem trang kết quả.
4. Đăng nhập admin.
5. Vào Đơn hàng để duyệt, xác nhận hoặc in vé.
6. Vào Quản lý chuyến hoặc Bến xe nếu cần trình bày phần quản trị.

## Ghi chú khi đưa lên GitHub

- Không commit file `.env` thật. Chỉ commit `.env.example`.
- Nếu thay đổi cấu trúc database, cập nhật lại `database.sql`.
- Nếu đổi cổng chạy, cập nhật cả script cấu hình và README.
