-- Replace this hash with one for your private password before the first database initialization.
-- It was generated from a discarded random value, so the seeded admin cannot log in until replaced.
INSERT INTO users (name, email, password_hash, role)
VALUES (
    'Everest Crate Admin',
    'admin@everestcrate.local',
    '$2y$12$n9Rt2jHEdT5dea0QWFJRd.he60WY3fjYaOF7DoHTkNxPUQ6dQppbe',
    'admin'
);

INSERT INTO categories (name, slug) VALUES
    ('Tea & Spices', 'tea-spices'),
    ('Clothing & Accessories', 'clothing-accessories'),
    ('Handicrafts', 'handicrafts'),
    ('Gifts', 'gifts');

INSERT INTO products (category_id, name, description, price, stock, image) VALUES
    ((SELECT id FROM categories WHERE slug = 'tea-spices'), 'Ilam Orthodox Black Tea (100 g)', 'A malty black tea from Nepal''s Ilam tea-growing region, packed in a resealable pouch.', 13.50, 35, '/assets/images/products/ilam-orthodox-black-tea-100-g.jpg'),
    ((SELECT id FROM categories WHERE slug = 'tea-spices'), 'Kanchanjangha White Tea (50 g)', 'A delicate, gently dried white tea with a light floral aroma.', 19.00, 20, '/assets/images/products/kanchanjangha-white-tea-50-g.jpg'),
    ((SELECT id FROM categories WHERE slug = 'tea-spices'), 'Himalayan Timur Pepper (50 g)', 'Fragrant Nepali timur pepper with citrus notes, ready for grinding or seasoning.', 8.50, 45, '/assets/images/products/himalayan-timur-pepper-50-g.jpg'),
    ((SELECT id FROM categories WHERE slug = 'tea-spices'), 'Nepali Masala Chiya Blend (150 g)', 'A warming blend of black tea and aromatic spices for making masala chiya.', 9.75, 50, '/assets/images/products/nepali-masala-chiya-blend-150-g.jpg'),
    ((SELECT id FROM categories WHERE slug = 'tea-spices'), 'Whole Black Cardamom (100 g)', 'Smoky, whole black cardamom pods for curries, rice dishes, and spice blends.', 12.25, 35, '/assets/images/products/whole-black-cardamom-100-g.jpg'),
    ((SELECT id FROM categories WHERE slug = 'clothing-accessories'), 'Handwoven Dhaka Topi', 'A traditional Nepali cap woven in a colourful geometric Dhaka pattern.', 29.00, 14, '/assets/images/products/handwoven-dhaka-topi.jpg'),
    ((SELECT id FROM categories WHERE slug = 'clothing-accessories'), 'Dhaka Cotton Scarf', 'A lightweight cotton scarf featuring a classic handwoven Dhaka pattern.', 34.00, 20, '/assets/images/products/dhaka-cotton-scarf.jpg'),
    ((SELECT id FROM categories WHERE slug = 'clothing-accessories'), 'Yak Wool Beanie', 'A warm rib-knit beanie made with a soft yak-wool blend.', 28.50, 16, '/assets/images/products/yak-wool-beanie.jpg'),
    ((SELECT id FROM categories WHERE slug = 'clothing-accessories'), 'Himalayan Yak Wool Socks', 'Cosy, mid-weight socks made with a yak-wool blend for cool-weather comfort.', 18.00, 25, '/assets/images/products/himalayan-yak-wool-socks.jpg'),
    ((SELECT id FROM categories WHERE slug = 'handicrafts'), 'Hand-carved Wooden Singing Bowl', 'A small decorative singing bowl hand-carved from wood by a Nepali artisan.', 42.00, 8, '/assets/images/products/hand-carved-wooden-singing-bowl.jpg'),
    ((SELECT id FROM categories WHERE slug = 'handicrafts'), 'Lokta Paper Journal', 'A blank-page journal with a handmade lokta-paper cover and stitched binding.', 16.50, 30, '/assets/images/products/lokta-paper-journal.jpg'),
    ((SELECT id FROM categories WHERE slug = 'handicrafts'), 'Felted Wool Yak Ornament', 'A colourful, hand-felted wool yak ornament for a shelf or seasonal display.', 11.00, 40, '/assets/images/products/felted-wool-yak-ornament.jpg'),
    ((SELECT id FROM categories WHERE slug = 'handicrafts'), 'Carved Wooden Mask', 'A small hand-carved decorative mask inspired by traditional Himalayan designs.', 55.00, 6, '/assets/images/products/carved-wooden-mask.jpg'),
    ((SELECT id FROM categories WHERE slug = 'gifts'), 'Himalayan Tea Discovery Gift Set', 'A gift box with three tasting-size Nepali teas and a printed brewing guide.', 32.00, 18, '/assets/images/products/himalayan-tea-discovery-gift-set.jpg'),
    ((SELECT id FROM categories WHERE slug = 'gifts'), 'Nepali Artisan Welcome Gift Box', 'A curated gift box with lokta stationery, a Dhaka pouch, and Nepali tea.', 48.00, 10, '/assets/images/products/nepali-artisan-welcome-gift-box.jpg');
