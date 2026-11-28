<?php

/*
 * Made-up products for a test pharmacy or shop in Express POS Admin
 * (owner, 2026-11-25; plan R2's demo products), so its till, stock and
 * website have something in them. Rows in the product import's own
 * headings (ProductImportService): a pack row repeats the SKU with only the
 * pack columns. `stock` is what the demo delivery brings in, in each
 * product's own unit. No real business, brand or price list.
 */

$headings = ['Name', 'Category', 'Price', 'SKU', 'Unit', 'Cost price', 'Description', 'Class', 'Generic name', 'Strength', 'Form', 'Pack name', 'Pack units', 'Pack price', 'Pack cost price'];

return [
    'headings' => $headings,
    'pharmacy' => [
        'rows' => [
            ['Paracetamol 500mg', 'Pain relief', '0.50', 'DEMO-PARA', 'tablet', '0.30', 'For pain and fever.', 'OTC', 'Paracetamol', '500mg', 'Tablet', 'Strip of 10', '10', '4.50', '3.00'],
            ['', '', '', 'DEMO-PARA', '', '', '', '', '', '', '', 'Box of 100', '100', '40.00', '28.00'],
            ['Ibuprofen 400mg', 'Pain relief', '1.00', 'DEMO-IBU', 'tablet', '0.60', 'For pain and swelling.', 'Pharmacy', 'Ibuprofen', '400mg', 'Tablet', 'Strip of 10', '10', '9.00', '6.00'],
            ['Amoxicillin 500mg', 'Antibiotics', '2.00', 'DEMO-AMOX', 'capsule', '1.20', 'Antibiotic: on prescription only.', 'POM', 'Amoxicillin', '500mg', 'Capsule', 'Pack of 21', '21', '40.00', '24.00'],
            ['Tramadol 50mg', 'Pain relief', '3.00', 'DEMO-TRAM', 'capsule', '1.80', 'Controlled: on prescription only.', 'Controlled', 'Tramadol', '50mg', 'Capsule', '', '', '', ''],
            ['Artemether/Lumefantrine 20/120', 'Malaria', '25.00', 'DEMO-ACT', 'pack', '16.00', 'Adult course of 24 tablets.', 'Pharmacy', 'Artemether/Lumefantrine', '20/120mg', 'Tablet', '', '', '', ''],
            ['Vitamin C 1000mg', 'Vitamins', '1.50', 'DEMO-VITC', 'tablet', '0.90', 'Effervescent tablets.', 'OTC', 'Ascorbic acid', '1000mg', 'Effervescent tablet', 'Tube of 20', '20', '25.00', '16.00'],
            ['Oral rehydration salts', 'Stomach', '2.50', 'DEMO-ORS', 'sachet', '1.50', 'One sachet in a litre of clean water.', 'OTC', 'ORS', '20.5g', 'Powder', '', '', '', ''],
            ['Cough syrup 100ml', 'Cough and cold', '18.00', 'DEMO-COUGH', 'bottle', '11.00', 'For dry and chesty coughs.', 'OTC', '', '100ml', 'Syrup', '', '', '', ''],
            ['Hand sanitiser 250ml', 'Personal care', '15.00', 'DEMO-SANI', 'bottle', '9.00', '', '', '', '', '', '', '', '', ''],
            ['Baby diapers (size 3)', 'Baby care', '85.00', 'DEMO-NAPPY', 'pack', '60.00', 'Pack of 40.', '', '', '', '', '', '', '', ''],
            ['Digital thermometer', 'Devices', '45.00', 'DEMO-THERM', 'piece', '28.00', '', '', '', '', '', '', '', '', ''],
        ],
        'stock' => ['DEMO-PARA' => 1000, 'DEMO-IBU' => 300, 'DEMO-AMOX' => 210, 'DEMO-TRAM' => 60, 'DEMO-ACT' => 20, 'DEMO-VITC' => 200, 'DEMO-ORS' => 100, 'DEMO-COUGH' => 24, 'DEMO-SANI' => 30, 'DEMO-NAPPY' => 12, 'DEMO-THERM' => 10],
    ],
    'shop' => [
        'rows' => [
            ['Rice 5kg bag', 'Grocery', '95.00', 'DEMO-RICE', 'bag', '78.00', '', '', '', '', '', '', '', '', ''],
            ['Cooking oil 1L', 'Grocery', '32.00', 'DEMO-OIL', 'bottle', '25.00', '', '', '', '', '', 'Carton of 12', '12', '370.00', '290.00'],
            ['Sugar 1kg', 'Grocery', '18.00', 'DEMO-SUGAR', 'bag', '14.00', '', '', '', '', '', '', '', '', ''],
            ['Chocolate drink 400g', 'Breakfast', '45.00', 'DEMO-CHOC', 'tin', '36.00', '', '', '', '', '', '', '', '', ''],
            ['Bottled water 500ml', 'Drinks', '2.50', 'DEMO-WATER', 'bottle', '1.50', '', '', '', '', '', 'Pack of 12', '12', '27.00', '17.00'],
            ['Soft drink 350ml', 'Drinks', '7.00', 'DEMO-SODA', 'can', '5.00', '', '', '', '', '', 'Pack of 24', '24', '160.00', '115.00'],
            ['Sliced bread', 'Bakery', '20.00', 'DEMO-BREAD', 'loaf', '15.00', '', '', '', '', '', '', '', '', ''],
            ['Tomato paste 400g', 'Grocery', '12.00', 'DEMO-TOMATO', 'tin', '9.00', '', '', '', '', '', '', '', '', ''],
            ['Sardines in oil', 'Grocery', '15.00', 'DEMO-SARDINE', 'tin', '11.00', '', '', '', '', '', 'Carton of 50', '50', '700.00', '540.00'],
            ['Laundry soap bar', 'Household', '6.00', 'DEMO-SOAP', 'bar', '4.00', '', '', '', '', '', '', '', '', ''],
            ['Washing powder 1kg', 'Household', '35.00', 'DEMO-POWDER', 'bag', '27.00', '', '', '', '', '', '', '', '', ''],
            ['Toilet roll', 'Household', '4.00', 'DEMO-TOILET', 'roll', '2.80', '', '', '', '', '', 'Pack of 10', '10', '38.00', '27.00'],
        ],
        'stock' => ['DEMO-RICE' => 20, 'DEMO-OIL' => 48, 'DEMO-SUGAR' => 40, 'DEMO-CHOC' => 24, 'DEMO-WATER' => 240, 'DEMO-SODA' => 96, 'DEMO-BREAD' => 15, 'DEMO-TOMATO' => 60, 'DEMO-SARDINE' => 100, 'DEMO-SOAP' => 80, 'DEMO-POWDER' => 30, 'DEMO-TOILET' => 100],
    ],
];
