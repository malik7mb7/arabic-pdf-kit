<?php

// Sample data for every template. Used by examples/build.php and by the tests.

declare(strict_types=1);

return [
    'invoice' => [
        'data' => [
            'number' => 'INV-2026-0147',
            'date' => '2026-12-10 10:30',
            'dueDate' => '2026-12-24',
            'currency' => 'JOD',
            'taxRate' => 16,
            'seller' => [
                'name' => 'شركة النخبة للحلول التقنية',
                'address' => 'عمّان، شارع وصفي التل، مجمع 120',
                'taxNumber' => '012345678',
                'phone' => '+962 6 555 0147',
                'email' => 'billing@example.com',
            ],
            'buyer' => [
                'name' => 'مؤسسة الريادة للتجارة',
                'address' => 'إربد، شارع الجامعة',
                'taxNumber' => '098765432',
            ],
            'items' => [
                ['description' => 'تصميم موقع إلكتروني متجاوب', 'quantity' => 1, 'price' => '850.000'],
                ['description' => 'استضافة سنوية Cloud Pro', 'quantity' => 1, 'price' => '120.000'],
                ['description' => 'ساعات دعم فني', 'quantity' => '12.5', 'unit' => 'ساعة', 'price' => '15.000', 'discount' => '7.500'],
            ],
            'notes' => 'يُرجى التحويل إلى الحساب البنكي المذكور خلال أربعة عشر يوماً.',
        ],
        'options' => ['hijri' => true, 'qr' => 'https://example.com/invoices/INV-2026-0147'],
    ],
    'invoice-zatca' => [
        'type' => 'invoice',
        'data' => [
            'number' => 'SIM-000981',
            'date' => '2026-12-10T09:15:00+03:00',
            'currency' => 'SAR',
            'taxRate' => 15,
            'seller' => ['name' => 'مؤسسة الواحة للتجارة', 'taxNumber' => '310122393500003', 'address' => 'الرياض، حي العليا'],
            'items' => [
                ['description' => 'قهوة عربية 500 غرام', 'quantity' => 2, 'price' => '45.00'],
                ['description' => 'تمر سكري 1 كغ', 'quantity' => 1, 'price' => '60.00'],
            ],
        ],
        'options' => ['zatca' => true, 'lang' => 'both', 'timeZone' => 'Asia/Riyadh'],
    ],
    'quote' => [
        'data' => [
            'number' => 'Q-2026-031',
            'date' => '2026-12-10',
            'validUntil' => '2027-01-09',
            'currency' => 'SAR',
            'taxRate' => 15,
            'seller' => ['name' => 'مكتب الإتقان للاستشارات', 'phone' => '+966 11 555 0100'],
            'buyer' => ['name' => 'شركة المدار القابضة'],
            'items' => [
                ['description' => 'دراسة جدوى لمشروع تجاري', 'price' => '9500.00'],
                ['description' => 'خطة تسويق لسنة واحدة', 'price' => '4200.00'],
            ],
            'terms' => 'الأسعار تشمل الزيارات الميدانية داخل مدينة الرياض.',
        ],
        'options' => ['digits' => 'arabic', 'color' => '#7c2d12'],
    ],
    'receipt' => [
        'data' => [
            'number' => 'R-5521',
            'date' => '2026-12-10',
            'currency' => 'JOD',
            'amount' => '1250.750',
            'issuer' => ['name' => 'جمعية الأمل الخيرية', 'address' => 'الزرقاء، الأردن'],
            'receivedFrom' => 'السيد أحمد محمود العلي',
            'for' => 'تبرع لمشروع كسوة الشتاء',
            'method' => 'cheque',
            'chequeNumber' => '004512',
            'bank' => 'البنك العربي',
            'receivedBy' => 'سارة خالد',
        ],
        'options' => ['hijri' => true, 'color' => '#1d4ed8'],
    ],
    'certificate' => [
        'data' => [
            'title' => 'شهادة إتمام دورة',
            'recipient' => 'ليلى عبد الرحمن',
            'body' => 'تقديراً لإتمامها دورة تطوير تطبيقات الويب بنجاح، بواقع 40 ساعة تدريبية.',
            'date' => '2026-12-10',
            'number' => 'CERT-2026-118',
            'issuer' => ['name' => 'أكاديمية المستقبل للتدريب'],
            'signatures' => [
                ['name' => 'د. سامي الحسن', 'role' => 'مدير الأكاديمية'],
                ['name' => 'م. هالة يوسف', 'role' => 'المدربة'],
            ],
        ],
        'options' => ['hijri' => true, 'qr' => 'https://example.com/verify/CERT-2026-118', 'color' => '#7a5c12'],
    ],
];
