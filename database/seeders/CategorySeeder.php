<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Information Technology',     'description' => 'Software, hardware, and IT services'],
            ['name' => 'Design & Creative',          'description' => 'UI/UX, graphic design, and creative work'],
            ['name' => 'Marketing & Sales',          'description' => 'Digital marketing, SEO, and sales'],
            ['name' => 'Finance & Accounting',       'description' => 'Accounting, banking, and finance roles'],
            ['name' => 'Human Resources',            'description' => 'Recruitment, HR management, and training'],
            ['name' => 'Engineering',                'description' => 'Mechanical, civil, and electrical engineering'],
            ['name' => 'Healthcare & Medical',       'description' => 'Doctors, nurses, and healthcare staff'],
            ['name' => 'Education & Teaching',       'description' => 'Teachers, tutors, and academic roles'],
            ['name' => 'Customer Service',           'description' => 'Support, call center, and customer relations'],
            ['name' => 'Operations & Logistics',     'description' => 'Supply chain, warehousing, and logistics'],
            ['name' => 'Legal & Compliance',         'description' => 'Legal counsel, compliance, and regulatory'],
            ['name' => 'Data Science & Analytics',   'description' => 'Data analysis, machine learning, and BI'],
            ['name' => 'Project Management',         'description' => 'Project managers and business analysts'],
            ['name' => 'Writing & Content',          'description' => 'Content writing, copywriting, and journalism'],
            ['name' => 'Other',                      'description' => 'Roles that do not fit other categories'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['slug' => Str::slug($category['name'])],
                [
                    'name'        => $category['name'],
                    'description' => $category['description'],
                    'is_active'   => true,
                ]
            );
        }

        $this->command->info('✅ ' . count($categories) . ' categories seeded.');
    }
}