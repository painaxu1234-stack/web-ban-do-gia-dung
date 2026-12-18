"""Validate MariaDB migrations using bootstrap mode: no sockets, no live DB."""
from pathlib import Path
import re, subprocess, tempfile, sys

ROOT = Path(__file__).resolve().parents[1]
MYSQL = ROOT.parents[1] / 'mysql'
if not (MYSQL / 'bin/mysqld.exe').is_file():
    raise SystemExit('This offline migration check expects the local Windows XAMPP MariaDB.')
scratch = Path(tempfile.mkdtemp(prefix='giadung-schema-', dir='D:/workspace'))
database = 'offline_marketplace_check'
base = (ROOT / 'database.sql/web_gia_dung.sql').read_text(encoding='utf-8-sig')
base = re.sub(r'CREATE DATABASE[^;]+;|USE web_gia_dung;', '', base, flags=re.I)
setup = (ROOT / 'scripts/setup.php').read_text(encoding='utf-8')
files = re.findall(r"/database.sql/([^']+\.sql)", setup)
files = [name for name in files if name != 'web_gia_dung.sql']
migrations = '\n'.join((ROOT / 'database.sql' / name).read_text(encoding='utf-8-sig') for name in files)
marker = (scratch / 'verified.txt').as_posix()
checks = f"""
CREATE TABLE migration_assertion(ok TINYINT CHECK(ok=1));
INSERT INTO migration_assertion SELECT COUNT(*)=1 FROM vouchers WHERE code='OFFLINE_TEST' AND per_user_limit=2 AND used_count=1;
INSERT INTO migration_assertion SELECT COUNT(*)=6 FROM information_schema.columns WHERE table_schema='{database}' AND table_name='resale_listings' AND column_name IN ('item_condition','pickup_area','weight_grams','length_cm','width_cm','height_cm');
INSERT INTO migration_assertion SELECT COUNT(*)=2 FROM information_schema.columns WHERE table_schema='{database}' AND table_name='order_items' AND column_name IN ('product_name','variant_name');
INSERT INTO migration_assertion SELECT COUNT(*)=1 FROM information_schema.columns WHERE table_schema='{database}' AND table_name='orders' AND column_name='shipping_method';
INSERT INTO migration_assertion SELECT COUNT(*)=2 FROM information_schema.columns WHERE table_schema='{database}' AND table_name='resale_listings' AND column_name IN ('quantity_total','fulfillment_mode');
INSERT INTO migration_assertion SELECT COUNT(*)=2 FROM information_schema.columns WHERE table_schema='{database}' AND table_name='order_items' AND column_name IN ('fulfillment_method','fulfillment_area');
INSERT INTO migration_assertion SELECT COUNT(*)=1 FROM vouchers WHERE code='OFFLINE_TEST' AND applies_to='shop';
SELECT 'MIGRATIONS_PASSED' INTO DUMPFILE '{marker}';
"""
fixture = """
INSERT INTO vouchers(code,discount_type,discount_value,min_order,max_usage,per_user_limit,new_customer_only,campaign_type,campaign_name,starts_at,expires_at,is_active,used_count)
VALUES ('OFFLINE_TEST','percent',12.50,1234.50,100,2,0,'event','Test offline','2026-11-20 00:00:00','2026-11-21 00:00:00',1,1);
"""
# Exercise the actual production INSERT shape against MariaDB, not a retyped SQL.
checkout_source = (ROOT / 'cart/place_order.php').read_text(encoding='utf-8')
order_insert = re.search(r'prepare\("(INSERT INTO orders\([^"\n]+)"\)', checkout_source)[1]
values = ['2', "'Khach test'", "'0909123456'", 'NULL', "'Dia chi test'", "'Offline fixture'", "'cod'", 'NULL', '50000', '30000', "'delivery'", '500000', '480000', '480000']
assert order_insert.count('?') == len(values), 'Checkout parameter count'
for value in values:
    order_insert = order_insert.replace('?', value, 1)
checks = order_insert + ";\nSET @test_order=LAST_INSERT_ID();\n" + checks.replace("SELECT 'MIGRATIONS_PASSED'", "INSERT INTO migration_assertion SELECT final_amount=480000 AND shipping_fee=30000 AND shipping_method='delivery' FROM orders WHERE id=@test_order;\nSELECT 'MIGRATIONS_PASSED'")
sql = f'CREATE DATABASE {database} CHARACTER SET utf8mb4;\nUSE {database};\n' + base + '\n' + migrations + '\n' + fixture + '\n' + migrations + '\n' + checks
(scratch / 'input.sql').write_text(sql, encoding='utf-8')
command = [str(MYSQL / 'bin/mysqld.exe'), '--no-defaults', '--bootstrap', '--skip-networking', '--skip-grant-tables', '--console', f'--basedir={MYSQL}', f'--datadir={scratch}', '--innodb-buffer-pool-size=32M']
result = subprocess.run(command, input=sql.encode('utf-8'), stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=50, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
(scratch / 'result.log').write_bytes(result.stdout)
if result.returncode or not (scratch / 'verified.txt').is_file():
    sys.stdout.buffer.write(result.stdout[-6000:])
    raise SystemExit(f'Migration check failed; diagnostics: {scratch}')
print(f'PASS {len(files)} migrations applied twice on a fresh MariaDB fixture; custom voucher preserved.')
print('PASS resale package, shipping method and invoice snapshot schema.')
print('No network listener opened; live shop data untouched.')
