INSERT INTO categories (name) VALUES
('Female only'),
('Male only'),
('Co-ed'),
('Students only'),
('Working professionals'),
('Family or couple friendly')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO boarding_houses (id, name, description, address, latitude, longitude, category_id, cover_image, house_rules, contact_number) VALUES
(1, 'Sunrise Dormitory', 'Clean and budget-friendly boarding house near NEMSU Cantilan with shared amenities and a friendly environment.', 'Main Street, Cantilan, Surigao del Sur', 9.3307780, 125.9667230, 3, NULL, 'No smoking inside rooms. Quiet hours after 10 PM.', '09171234567'),
(2, 'Haven Suites', 'A comfortable place for students and professionals with WiFi, safe rooms, and flexible room options.', 'Near Cantilan Public Market, Surigao del Sur', 9.3364860, 125.9801760, 4, NULL, 'Keep shared spaces clean. Visitors are allowed only during the day.', '09182345678'),
(3, 'Green Valley Boarding House', 'Family-friendly and quiet setting with larger rooms and a convenient location close to the campus.', 'Lanuza Road, Cantilan, Surigao del Sur', 9.3338050, 125.9758180, 6, NULL, 'Please respect the quiet policy and shared spaces.', '09193456789')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), address = VALUES(address), latitude = VALUES(latitude), longitude = VALUES(longitude), category_id = VALUES(category_id), cover_image = VALUES(cover_image), house_rules = VALUES(house_rules), contact_number = VALUES(contact_number);

INSERT INTO rooms (id, boarding_house_id, room_number, room_type, monthly_rate, capacity, has_own_cr, has_wifi, water_electricity_included, allows_cooking, has_aircon, inclusions, status) VALUES
(1, 1, 'A1', 'bedspace', 1500.00, 2, 0, 1, 1, 0, 0, 'Bed, cabinet, fan, WiFi', 'vacant'),
(2, 1, 'A2', 'shared', 2200.00, 2, 1, 1, 1, 1, 0, 'Bed, desk, shared CR, kitchen access', 'vacant'),
(3, 1, 'B1', 'solo', 3000.00, 1, 1, 1, 1, 0, 1, 'Private room, desk, aircon', 'occupied'),
(4, 2, '101', 'bedspace', 1800.00, 3, 0, 1, 1, 0, 0, 'Bed, desk, WiFi, laundry access', 'vacant'),
(5, 2, '102', 'solo', 3500.00, 1, 1, 1, 1, 0, 1, 'Private room, aircon, WiFi', 'vacant'),
(6, 3, 'Unit 2', 'studio', 4200.00, 1, 1, 1, 1, 1, 1, 'Full studio, kitchen, WiFi', 'vacant')
ON DUPLICATE KEY UPDATE boarding_house_id = VALUES(boarding_house_id), room_number = VALUES(room_number), room_type = VALUES(room_type), monthly_rate = VALUES(monthly_rate), capacity = VALUES(capacity), has_own_cr = VALUES(has_own_cr), has_wifi = VALUES(has_wifi), water_electricity_included = VALUES(water_electricity_included), allows_cooking = VALUES(allows_cooking), has_aircon = VALUES(has_aircon), inclusions = VALUES(inclusions), status = VALUES(status);

-- Room photos are added through the admin image manager after real files are uploaded.
DELETE FROM room_images WHERE file_name LIKE 'sample-room-%';

INSERT INTO inquiries (id, room_id, name, contact, message, status) VALUES
(1, 1, 'John Doe', '09190011223', 'Is the room still available for next month?', 'new')
ON DUPLICATE KEY UPDATE room_id = VALUES(room_id), name = VALUES(name), contact = VALUES(contact), message = VALUES(message), status = VALUES(status);
