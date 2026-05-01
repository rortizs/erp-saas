<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Module;

class ModuleSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        $modules = [
            [
                'name' => 'pos',
                'display_name' => 'Point of Sale',
                'description' => 'Complete POS system with cash register, sales, inventory tracking, and reporting.',
                'icon' => 'heroicon-o-calculator',
                'color' => '#10b981', // Green
                'monthly_price' => 29.99,
                'yearly_price' => 299.99,
                'is_active' => true,
                'permissions' => [
                    'pos.view',
                    'pos.sales.create',
                    'pos.sales.view', 
                    'pos.cash_register.open',
                    'pos.cash_register.close',
                    'pos.inventory.view',
                    'pos.reports.view'
                ],
                'settings' => [
                    'default_tax_rate' => 0.12,
                    'allow_negative_stock' => false,
                    'auto_print_receipts' => true,
                    'cash_drawer_enabled' => true
                ],
                'sort_order' => 1
            ],
            [
                'name' => 'accounting',
                'display_name' => 'Accounting',
                'description' => 'Full accounting system with chart of accounts, journal entries, financial reports, and period closing.',
                'icon' => 'heroicon-o-calculator',
                'color' => '#3b82f6', // Blue
                'monthly_price' => 49.99,
                'yearly_price' => 499.99,
                'is_active' => true,
                'permissions' => [
                    'accounting.view',
                    'accounting.accounts.manage',
                    'accounting.entries.create',
                    'accounting.entries.view',
                    'accounting.reports.view',
                    'accounting.periods.close'
                ],
                'settings' => [
                    'fiscal_year_start' => '01-01',
                    'default_currency' => 'GTQ',
                    'auto_numbering' => true,
                    'require_approval' => false
                ],
                'sort_order' => 2
            ],
            [
                'name' => 'inventory',
                'display_name' => 'Inventory Management',
                'description' => 'Advanced inventory management with multi-location tracking, transfers, and adjustments.',
                'icon' => 'heroicon-o-cube',
                'color' => '#f59e0b', // Amber
                'monthly_price' => 19.99,
                'yearly_price' => 199.99,
                'is_active' => true,
                'permissions' => [
                    'inventory.view',
                    'inventory.products.manage',
                    'inventory.adjustments.create',
                    'inventory.transfers.create',
                    'inventory.reports.view'
                ],
                'settings' => [
                    'low_stock_threshold' => 10,
                    'enable_barcode_scanning' => true,
                    'auto_reorder' => false,
                    'track_serial_numbers' => false
                ],
                'sort_order' => 3
            ],
            [
                'name' => 'crm',
                'display_name' => 'Customer Relationship Management',
                'description' => 'CRM system for managing customers, leads, opportunities, and sales pipeline.',
                'icon' => 'heroicon-o-users',
                'color' => '#ec4899', // Pink
                'monthly_price' => 39.99,
                'yearly_price' => 399.99,
                'is_active' => true,
                'permissions' => [
                    'crm.view',
                    'crm.customers.manage',
                    'crm.leads.manage',
                    'crm.opportunities.manage',
                    'crm.reports.view'
                ],
                'settings' => [
                    'auto_assign_leads' => false,
                    'email_integration' => true,
                    'pipeline_stages' => ['Lead', 'Qualified', 'Proposal', 'Negotiation', 'Closed Won', 'Closed Lost']
                ],
                'sort_order' => 4
            ],
            [
                'name' => 'reports',
                'display_name' => 'Advanced Reporting',
                'description' => 'Advanced reporting and analytics with custom dashboards and KPIs.',
                'icon' => 'heroicon-o-chart-bar',
                'color' => '#8b5cf6', // Violet
                'monthly_price' => 24.99,
                'yearly_price' => 249.99,
                'is_active' => true,
                'permissions' => [
                    'reports.view',
                    'reports.create',
                    'reports.export',
                    'reports.schedule',
                    'reports.dashboards.manage'
                ],
                'settings' => [
                    'auto_refresh_interval' => 300, // 5 minutes
                    'export_formats' => ['pdf', 'excel', 'csv'],
                    'email_reports' => true
                ],
                'sort_order' => 5
            ]
        ];

        foreach ($modules as $moduleData) {
            Module::updateOrCreate(
                ['name' => $moduleData['name']],
                $moduleData
            );
        }

        $this->command->info('Modules seeded successfully!');
    }
}
