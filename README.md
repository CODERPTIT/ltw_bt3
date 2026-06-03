# TransSpeed - He thong dat ve xe khach

Du an demo dat ve xe khach bang PHP thuan, MySQL, Bootstrap va Docker.

## Can cai gi?

Neu chay bang Docker, ban chi can cai:

- Git
- Docker Desktop

Khong can cai rieng PHP, Apache, MySQL, XAMPP hay WAMP. Docker se tu tao moi truong PHP + Apache + MySQL dung theo cau hinh cua du an.

Luu y: Docker Desktop can Windows 10/11 64-bit. Neu may la Windows 32-bit thi xem muc "May Windows 32-bit" ben duoi.

## Cai dat lan dau tren may moi

Lam phan nay neu may chua co Git hoac Docker.

### 0. Kiem tra may 64-bit hay 32-bit

Tren Windows, mo PowerShell va chay:

```powershell
[Environment]::Is64BitOperatingSystem
```

Ket qua:

- `True`: Windows 64-bit, co the cai Docker Desktop neu may du yeu cau.
- `False`: Windows 32-bit, khong dung Docker Desktop; xem muc "May Windows 32-bit".

Co the xem them thong tin he dieu hanh:

```powershell
Get-ComputerInfo | Select-Object OsName, OsArchitecture, WindowsVersion
```

Neu dung CMD:

```bat
wmic os get osarchitecture
```

Ket qua se hien `64-bit` hoac `32-bit`.

Tren macOS/Linux:

```bash
uname -m
```

Ket qua thuong gap:

- `x86_64`, `amd64`, `arm64`, `aarch64`: 64-bit.
- `i386`, `i686`: 32-bit.

### 1. Cai Git

Git dung de tai source code tu GitHub ve may.

Tren Windows:

- Vao trang: https://git-scm.com/download/win
- Tai ban Git for Windows.
- Chay file installer vua tai.
- Cac buoc cai dat co the de mac dinh va bam Next den khi cai xong.
- Sau khi cai xong, mo PowerShell hoac Git Bash va kiem tra:

```bash
git --version
```

Neu lenh hien ra version, vi du `git version ...`, la Git da cai thanh cong.

Tren macOS/Linux:

- Tai theo he dieu hanh tai: https://git-scm.com/downloads
- Cai xong thi kiem tra bang lenh `git --version`.

### 2. Cai Docker Desktop

Docker dung de tao san moi truong PHP + Apache + MySQL cho du an.

Tren Windows:

- Vao trang: https://www.docker.com/products/docker-desktop/
- Bam Download for Windows.
- Chay file Docker Desktop Installer.
- Khi cai dat, neu co tuy chon WSL 2 thi giu mac dinh.
- Cai xong thi restart may neu Docker yeu cau.
- Mo Docker Desktop.
- Doi den khi Docker Desktop hien trang thai dang chay.

Neu Docker bao loi lien quan WSL tren Windows, mo PowerShell bang quyen Administrator va chay:

```bash
wsl --update
```

Sau do restart may va mo lai Docker Desktop.

Kiem tra Docker:

```bash
docker --version
docker compose version
```

Neu 2 lenh tren deu hien version la Docker da cai thanh cong.

Tren macOS/Linux:

- Tai Docker Desktop theo he dieu hanh tai: https://www.docker.com/products/docker-desktop/
- Cai xong, mo Docker Desktop va kiem tra bang `docker --version`, `docker compose version`.

### 3. Kiem tra day du

Mo PowerShell, Terminal hoac Git Bash va chay:

```bash
git --version
docker --version
docker compose version
```

Neu 3 lenh tren deu hien version thi may da san sang chay du an.

## Chay nhanh bang Docker

1. Clone du an:

```bash
git clone <repo-url>
cd ltw-bt3
```

Thay `<repo-url>` bang link GitHub cua du an, vi du:

```bash
git clone https://github.com/username/ltw-bt3.git
cd ltw-bt3
```

2. Chay app:

```bash
docker compose up -d --build
```

3. Mo trinh duyet:

```text
Frontend:   http://localhost:8088
Admin:      http://localhost:8088/admin/dashboard.php
phpMyAdmin: http://localhost:8081
```

Tai khoan admin mac dinh:

```text
username: admin
password: admin123
```

Lan dau chay, MySQL se tu tao database `busticket` va import du lieu mau tu `database.sql`.

Tom lai: voi cach nay, nguoi pull code ve chi can Git + Docker Desktop. Khong can cai PHP tren may.

## Lenh hay dung

Dung container:

```bash
docker compose down
```

Xem log:

```bash
docker compose logs -f app
```

Reset database ve du lieu mau:

```bash
docker compose down -v
docker compose up -d --build
```

Luu y: lenh `down -v` se xoa volume database Docker hien tai.

## Cau hinh cong mac dinh

| Dich vu | Cong tren may | Ghi chu |
| --- | --- | --- |
| PHP/Apache | 8088 | Website chinh |
| phpMyAdmin | 8081 | Quan ly database |
| MySQL | 3307 | Tranh trung voi MySQL/XAMPP local cong 3306 |

Thong tin database trong Docker:

```text
Host trong container: db
Host tu may tinh:     localhost
Port tu may tinh:     3307
Database:             busticket
User:                 busticket
Password:             busticket123
Root password:        root123
```

## May Windows 32-bit

Windows 32-bit khong chay duoc Docker Desktop hien dai. Khi do dung WampServer/XAMPP 32-bit va import database thu cong.

Quan trong: du an can PHP 8.0 tro len. Khong dung ban WampServer/XAMPP qua cu chi co PHP 5.x hoac PHP 7.x.

Khuyen nghi: dung WampServer 32-bit archive chinh thuc:

```text
https://www.wampserver.com/version/32bits/
```

Neu dung XAMPP, trang tai chinh hien chu yeu dua ban Windows 64-bit. Voi may 32-bit, can tim ban XAMPP cu hon trong archive/SourceForge cua Apache Friends:

```text
https://sourceforge.net/projects/xampp/files/XAMPP%20Windows/
```

### Lay source code tren may 32-bit

Neu cai duoc Git thi clone nhu binh thuong:

```bash
git clone <repo-url>
```

Neu khong cai duoc Git, vao GitHub cua du an va tai file ZIP:

```text
Code -> Download ZIP
```

Sau do giai nen thu muc source code.

### Cai bang WampServer 32-bit

1. Tai WampServer 32-bit tu link tren.
2. Cai dat WampServer, co the de cau hinh mac dinh. Dam bao ban cai co PHP 8.0 tro len.
3. Mo WampServer.
4. Cho icon WampServer chuyen sang mau xanh.
5. Copy source code vao thu muc web, vi du:

```text
C:\wamp\www\ltw-bt3
```

Neu thu muc WampServer khac, dung thu muc `www` trong noi ban da cai.

6. Mo phpMyAdmin:

```text
http://localhost/phpmyadmin
```

7. Tao database moi ten:

```text
busticket
```

8. Chon database `busticket`, vao tab Import, chon file:

```text
database.sql
```

9. Copy file `.env.example` thanh `.env`.

10. Sua file `.env` nhu sau:

```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=busticket
DB_USER=root
DB_PASS=
```

11. Mo website:

```text
http://localhost/ltw-bt3
```

Admin:

```text
http://localhost/ltw-bt3/admin/dashboard.php
```

Tai khoan admin:

```text
username: admin
password: admin123
```

### Loi thuong gap tren Windows 32-bit

- Neu trang bao khong ket noi database: kiem tra WampServer da bat MySQL/MariaDB chua, database co ten `busticket` chua, va `.env` co dung user/password khong.
- Neu mo web thay download file PHP thay vi chay PHP: Apache/PHP cua WampServer chua chay dung, hay restart WampServer.
- Neu cong 80 bi chiem: doi cong Apache trong WampServer hoac tat ung dung dang dung cong 80.

## Chay khong dung Docker

Neu muon chay bang XAMPP/WAMP:

1. Tao database ten `busticket`.
2. Import file `database.sql`.
3. Copy `.env.example` thanh `.env` va sua thong tin database neu can.
4. Dat source code vao thu muc web server.
5. Mo app qua virtual host/local URL cua ban.

## Chuc nang chinh

- Khach hang tim chuyen, chon ghe, nhap thong tin va dat ve.
- Admin dang nhap, xem dashboard, quan ly chuyen xe.
- Admin xem don hang, duyet don, xac nhan thu tien, huy don va in ve.
- Admin quan ly ben xe/diem di/diem den.

## Cau truc du an

```text
ltw-bt3/
|-- admin/                 # Man hinh quan tri
|   |-- locations/         # Quan ly ben xe
|   |-- orders/            # Quan ly don hang
|   |-- trips/             # Quan ly chuyen xe
|   |-- auth_check.php
|   |-- dashboard.php
|   |-- layout.php
|   `-- access_denied.php
|-- docker/                # Cau hinh Docker/Apache/PHP
|-- assets/                # CSS va tai nguyen tinh
|-- booking.php            # Chon ghe
|-- checkout.php           # Nhap thong tin dat ve
|-- process_booking.php    # Xu ly tao don
|-- result.php             # Ket qua/ve dien tu
|-- search.php             # Tim chuyen
|-- index.php              # Trang chu
|-- login.php
|-- login_process.php
|-- logout.php
|-- db.php
|-- database.sql
`-- docker-compose.yml
```

## Luong chay nhanh

1. Mo trang chu va tim chuyen.
2. Chon chuyen, chon ghe, nhap thong tin khach hang.
3. Dat ve va xem trang ket qua.
4. Dang nhap admin.
5. Vao Don hang de duyet/xac nhan/in ve.
6. Vao Quan ly chuyen hoac Ben xe neu can trinh bay phan quan tri.

## Ghi chu khi dua len GitHub

- Khong commit file `.env` that. Chi commit `.env.example`.
- Neu thay doi cau truc database, cap nhat lai `database.sql`.
- Neu doi cong chay, cap nhat ca `docker-compose.yml` va README.
