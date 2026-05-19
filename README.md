# TransSpeed - He thong dat ve xe khach

Ban nay da duoc toi gian de trinh bay luong chinh cua he thong dat ve xe khach bang PHP thuan va MySQL.

## Chuc nang giu lai

- Khach hang tim chuyen, chon ghe, nhap thong tin va dat ve.
- Admin dang nhap, xem dashboard, quan ly chuyen xe.
- Admin xem don hang, duyet don, xac nhan thu tien, huy don va in ve.
- Admin quan ly ben xe/diem di/diem den.

## Cau truc hien tai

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

## Chay du an

```bash
docker compose up -d --build
```

Truy cap:

```text
Frontend:   http://localhost:8088
Admin:      http://localhost:8088/admin/dashboard.php
phpMyAdmin: http://localhost:8081
```

Tai khoan admin:

```text
username: admin
password: admin123
```

## Luong chay nhanh

1. Mo trang chu va tim chuyen.
2. Chon chuyen, chon ghe, nhap thong tin khach hang.
3. Dat ve va xem trang ket qua.
4. Dang nhap admin.
5. Vao Don hang de duyet/xac nhan/in ve.
6. Vao Quan ly chuyen hoac Ben xe neu can trinh bay phan quan tri.

## Da loai khoi ban toi gian

- Bao cao nang cao.
- Quan ly khach hang rieng.
- Tuyen co dinh/cai dat he thong.
- Export CSV/Excel.
- Webhook thanh toan gia lap.
- API goi y/realtime phu.
- Cron, docs, migrations, helper phu.
