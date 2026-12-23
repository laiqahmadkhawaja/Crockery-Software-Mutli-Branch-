-- Seed Data for Crockery, Steel & Electric ERP

INSERT IGNORE INTO roles (id, name) VALUES
(1, 'Owner / Super Admin'),
(2, 'Branch Manager'),
(3, 'Warehouse Manager'),
(4, 'Cashier'),
(5, 'Salesman'),
(6, 'Accountant');

INSERT IGNORE INTO branches (id, name, code, address, phone) VALUES
(1, 'Main Bazaar Branch', 'BR-01', 'Main Crockery Market, Hall Road', '0300-1112233'),
(2, 'City Plaza Branch', 'BR-02', 'City Center Plaza, Ground Floor', '0321-4445566');

INSERT IGNORE INTO warehouses (id, name, code, branch_id, location) VALUES
(1, 'Main Central Warehouse', 'WH-01', 1, 'Industrial Estate Gate 2'),
(2, 'City Plaza Godown', 'WH-02', 2, 'Plaza Basement B1');

-- Default Admin Login: admin / admin123
INSERT IGNORE INTO users (id, name, username, password_hash, role_id, branch_id) VALUES
(1, 'System Owner', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, NULL);

INSERT IGNORE INTO categories (id, name) VALUES
(1, 'Crockery'),
(2, 'Steel'),
(3, 'Electric');

INSERT IGNORE INTO sub_categories (id, category_id, name) VALUES
(1, 1, 'Dinner Sets'),
(2, 1, 'Tea Sets'),
(3, 1, 'Glassware'),
(4, 2, 'Pressure Cookers'),
(5, 2, 'Pots & Cutlery'),
(6, 3, 'Juicers & Blenders'),
(7, 3, 'Irons & Kettles');

INSERT IGNORE INTO suppliers (id, name, phone, city, balance) VALUES
(1, 'Lahore Bone China & Crockery', '0300-8889900', 'Lahore', 185000.00),
(2, 'Gujranwala Steel Works', '0333-7776655', 'Gujranwala', 120000.00),
(3, 'Karachi Electric Appliances', '0345-2223344', 'Karachi', 95000.00);

INSERT IGNORE INTO customers (id, name, phone, customer_type, balance) VALUES
(1, 'Walk-in Customer', '', 'retail', 0.00),
(2, 'Al-Madina Marriage Hall', '0300-5551122', 'wholesale', 25000.00),
(3, 'Sadiqabad Caterers', '0321-6664433', 'wholesale', 0.00);

INSERT IGNORE INTO products (id, sku, barcode, name, category_id, sub_category_id, supplier_id, unit, image_path, purchase_price, retail_price, wholesale_price, min_stock) VALUES
(1, 'CRK-101', '890100101', '72-Pc Bone China Dinner Set', 1, 1, 1, 'Set', 'uploads/products/dinner_set.svg', 14000.00, 18500.00, 17000.00, 4),
(2, 'CRK-102', '890100102', '18-Pc Royal Gold Tea Set', 1, 2, 1, 'Set', 'uploads/products/tea_set.svg', 4200.00, 5800.00, 5300.00, 6),
(3, 'CRK-103', '890100103', 'Crystal Water Glass Set (12 Pc)', 1, 3, 1, 'Box', 'uploads/products/glass_set.svg', 1800.00, 2600.00, 2350.00, 10),
(4, 'STL-201', '890100201', 'Majestic 9L Steel Pressure Cooker', 2, 4, 2, 'Pc', 'uploads/products/cooker.svg', 5500.00, 7200.00, 6700.00, 5),
(5, 'STL-202', '890100202', '5-Pc Heavy Stainless Steel Degchi Set', 2, 5, 2, 'Set', 'uploads/products/degchi.svg', 6800.00, 8900.00, 8200.00, 5),
(6, 'STL-203', '890100203', '24-Pc Luxury Steel Cutlery Box', 2, 5, 2, 'Box', 'uploads/products/cutlery.svg', 2900.00, 4100.00, 3700.00, 8),
(7, 'ELC-301', '890100301', '3-in-1 Heavy Duty Juicer Blender', 3, 6, 3, 'Pc', 'uploads/products/juicer.svg', 5200.00, 6900.00, 6400.00, 6),
(8, 'ELC-302', '890100302', 'Steam Dry Iron 1200W Non-Stick', 3, 7, 3, 'Pc', 'uploads/products/iron.svg', 2600.00, 3600.00, 3300.00, 8),
(9, 'ELC-303', '890100303', '1.8L Stainless Electric Kettle', 3, 7, 3, 'Pc', 'uploads/products/kettle.svg', 2100.00, 3000.00, 2750.00, 8);

INSERT IGNORE INTO inventory_stock (product_id, location_type, location_id, good_qty, bad_qty) VALUES
(1,'branch',1,12,2),(1,'branch',2,18,0),(1,'warehouse',1,40,0),(1,'warehouse',2,25,0),
(2,'branch',1,14,0),(2,'branch',2,20,0),(2,'warehouse',1,35,1),(2,'warehouse',2,20,0),
(3,'branch',1,22,0),(3,'branch',2,15,3),(3,'warehouse',1,50,0),(3,'warehouse',2,30,0),
(4,'branch',1,10,0),(4,'branch',2,16,0),(4,'warehouse',1,30,0),(4,'warehouse',2,18,0),
(5,'branch',1,9,0),(5,'branch',2,14,0),(5,'warehouse',1,28,0),(5,'warehouse',2,15,0),
(6,'branch',1,18,0),(6,'branch',2,24,0),(6,'warehouse',1,45,0),(6,'warehouse',2,22,0),
(7,'branch',1,11,0),(7,'branch',2,15,0),(7,'warehouse',1,32,0),(7,'warehouse',2,20,0),
(8,'branch',1,16,0),(8,'branch',2,22,0),(8,'warehouse',1,40,0),(8,'warehouse',2,24,0),
(9,'branch',1,19,0),(9,'branch',2,25,0),(9,'warehouse',1,42,0),(9,'warehouse',2,26,0);

INSERT IGNORE INTO commission_settings (id, target_threshold, target_commission_pct, profit_bonus_pct, commission_scope, profit_bonus_scope) VALUES
(1, 150000.00, 1.00, 5.00, 'full_sales', 'all_sales');

INSERT IGNORE INTO salesmen (id, name, phone, branch_id, basic_salary) VALUES
(1,'Bilal Ahmed','0301-1000001',1,25000.00),
(2,'Usman Tariq','0301-1000002',1,25000.00),
(3,'Hamza Raza','0301-1000003',1,22000.00),
(4,'Saad Malik','0301-1000004',1,22000.00),
(5,'Zain Abbas','0301-1000005',1,20000.00),
(6,'Kamran Ali','0321-2000001',2,26000.00),
(7,'Faisal Mahmood','0321-2000002',2,25000.00),
(8,'Noman Sheikh','0321-2000003',2,24000.00),
(9,'Adnan Qureshi','0321-2000004',2,24000.00),
(10,'Hassan Butt','0321-2000005',2,22000.00),
(11,'Imran Siddiqui','0321-2000006',2,22000.00),
(12,'Waqas Javed','0321-2000007',2,20000.00),
(13,'Danish Iqbal','0321-2000008',2,20000.00),
(14,'Salman Khan','0321-2000009',2,20000.00),
(15,'Taimoor Shah','0321-2000010',2,20000.00);

INSERT IGNORE INTO salesmen_advances (id, salesman_id, branch_id, amount, note) VALUES
(1, 1, 1, 2000.00, 'Mid-month cash advance'),
(2, 6, 2, 3000.00, 'Personal advance');

INSERT IGNORE INTO sales_invoices (id, invoice_no, branch_id, customer_id, salesman_id, sale_type, payment_method, subtotal, discount, total_amount, paid_amount, total_cost, total_profit) VALUES
(1, 'INV-2612-1001', 1, 2, 1, 'wholesale', 'Cash', 166500.00, 0.00, 166500.00, 166500.00, 126000.00, 40500.00),
(2, 'INV-2612-1002', 1, 1, 2, 'retail', 'Cash', 149999.00, 0.00, 149999.00, 149999.00, 118000.00, 31999.00),
(3, 'INV-2612-1003', 2, 3, 6, 'wholesale', 'Bank', 185000.00, 0.00, 185000.00, 185000.00, 140000.00, 45000.00),
(4, 'INV-2612-1004', 2, 1, 7, 'retail', 'Cash', 89000.00, 0.00, 89000.00, 89000.00, 68000.00, 21000.00);

INSERT IGNORE INTO sales_invoice_items (id, invoice_id, product_id, qty, unit_price, cost_price, line_total, line_profit) VALUES
(1, 1, 1, 9, 18500.00, 14000.00, 166500.00, 40500.00),
(2, 2, 4, 20, 7200.00, 5500.00, 144000.00, 34000.00),
(3, 2, 9, 2, 2999.50, 2100.00, 5999.00, 1799.00),
(4, 3, 1, 10, 18500.00, 14000.00, 185000.00, 45000.00),
(5, 4, 5, 10, 8900.00, 6800.00, 89000.00, 21000.00);

INSERT IGNORE INTO bad_stock_logs (id, claim_no, product_id, location_type, location_id, supplier_id, qty, unit_cost, reason, status) VALUES
(1, 'CLM-1001', 1, 'branch', 1, 1, 2, 14000.00, 'Dinner plates cracked during display shifting', 'pending'),
(2, 'CLM-1002', 3, 'branch', 2, 1, 3, 1800.00, 'Box dropped during unloading', 'pending'),
(3, 'CLM-1003', 2, 'warehouse', 1, 1, 1, 4200.00, 'Teapot lid broken in carton', 'credited');

INSERT IGNORE INTO transactions (id, ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description) VALUES
(1, 'INV-2612-1001', 1, 'Sale', 'Cash', 'Sales Revenue', 166500.00, 'customer', 2, 'Al-Madina Marriage Hall', 'Wholesale sale (Bilal Ahmed)'),
(2, 'INV-2612-1002', 1, 'Sale', 'Cash', 'Sales Revenue', 149999.00, 'customer', 1, 'Walk-in Customer', 'Retail sale (Usman Tariq)'),
(3, 'INV-2612-1003', 2, 'Sale', 'Bank', 'Sales Revenue', 185000.00, 'customer', 3, 'Sadiqabad Caterers', 'Wholesale sale (Kamran Ali)'),
(4, 'INV-2612-1004', 2, 'Sale', 'Cash', 'Sales Revenue', 89000.00, 'customer', 1, 'Walk-in Customer', 'Retail sale (Faisal Mahmood)'),
(5, 'EXP-1001', 1, 'Expense', 'Utility Expense', 'Cash', 12000.00, 'expense', NULL, 'WAPDA / Shop Rent', 'Branch 1 electricity & utility bill'),
(6, 'GRN-1001', 2, 'Purchase', 'Inventory', 'Accounts Payable', 95000.00, 'supplier', 3, 'Karachi Electric Appliances', 'Stock replenishment GRN-1001');
