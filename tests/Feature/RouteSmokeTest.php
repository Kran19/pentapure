<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function createUser(string $role): User
    {
        return User::create([
            'name' => "User {$role}",
            'email' => strtolower($role) . '@example.com',
            'password' => 'password123',
            'role' => $role,
            'branch' => 'Main Branch',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_admin_routes_return_200(): void
    {
        $admin = $this->createUser('ADMIN');
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $routes = [
            '/admin/dashboard',
            '/admin/users',
            '/admin/products',
            '/admin/stock',
            '/admin/po',
            '/admin/logs',
            '/admin/cashier-logs',
            '/admin/grades',
            '/admin/notifications',
            '/admin/categories',
            '/admin/dispatch-activity',
            '/admin/cashier-overview',
            '/admin/vault-management',
        ];

        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }

        $homeResponse = $this->withSession($session)->get('/admin/home');
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('Total Sales Order');
        $homeResponse->assertSee('Pending Purchase Order');
        $homeResponse->assertSee('Packaging Stock');
        $homeResponse->assertSee('type=raw');
        $homeResponse->assertSee('type=semi');
        $homeResponse->assertSee('type=finished');
        $homeResponse->assertSee('type=packaging');
        $homeResponse->assertDontSee('Total Revenue');
        // When low stock count is 0, zero-stock cards are hidden
        $homeResponse->assertDontSee('Raw Material Low Stock: 0');
        $homeResponse->assertDontSee('Packaging Low Stock: 0');
    }

    public function test_admin_dashboard_shows_only_positive_low_stock_cards_with_filter_link(): void
    {
        $admin = $this->createUser('ADMIN');
        $session = ['auth_user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'ADMIN']];

        $product = \App\Models\Product::create([
            'name' => 'Tomato Puree',
            'type' => 'SEMI',
            'unit' => 'kg',
            'threshold' => 100,
            'is_active' => true,
        ]);

        $loc = \App\Models\Location::firstOrCreate(['name' => 'Cold Storage']);

        \App\Models\Stock::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'stage' => 'SEMI',
            'location_id' => $loc->id,
            'quantity' => 20,
            'transaction_type' => 'IN',
        ]);

        $response = $this->withSession($session)->get('/admin/home');
        $response->assertStatus(200);

        // Shows semi-finished low stock card with count 1
        $response->assertSee('Semi-Finished Low Stock: 1');
        $response->assertSee('low_stock=1');

        // Does not show raw, finished, or packaging since their count is 0
        $response->assertDontSee('Raw Material Low Stock');
        $response->assertDontSee('FG Low Stock');
        $response->assertDontSee('Packaging Low Stock');
    }

    public function test_raw_routes_return_200(): void
    {
        $raw = $this->createUser('RAW');
        $session = ['auth_user' => ['id' => $raw->id, 'name' => $raw->name, 'role' => 'RAW']];

        $routes = ['/raw/home', '/raw/action', '/raw/po', '/raw/history', '/raw/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_semi_routes_return_200(): void
    {
        $semi = $this->createUser('SEMI');
        $session = ['auth_user' => ['id' => $semi->id, 'name' => $semi->name, 'role' => 'SEMI']];

        $routes = ['/semi/home', '/semi/action', '/semi/po', '/semi/history', '/semi/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_finished_routes_return_200(): void
    {
        $finished = $this->createUser('FINISHED');
        $session = ['auth_user' => ['id' => $finished->id, 'name' => $finished->name, 'role' => 'FINISHED']];

        $routes = ['/finished/home', '/finished/action', '/finished/po', '/finished/history', '/finished/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_sales_routes_return_200(): void
    {
        $sales = $this->createUser('SALES');
        $session = ['auth_user' => ['id' => $sales->id, 'name' => $sales->name, 'role' => 'SALES']];

        $routes = ['/sales/home', '/sales/action', '/sales/history', '/sales/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_dispatch_routes_return_200(): void
    {
        $dispatch = $this->createUser('DISPATCH');
        $session = ['auth_user' => ['id' => $dispatch->id, 'name' => $dispatch->name, 'role' => 'DISPATCH']];

        $routes = ['/dispatch/home', '/dispatch/action', '/dispatch/history', '/dispatch/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_cashier_routes_return_200(): void
    {
        $cashier = $this->createUser('CASHIER');
        $session = ['auth_user' => ['id' => $cashier->id, 'name' => $cashier->name, 'role' => 'CASHIER']];

        $routes = ['/cashier/home', '/cashier/action', '/cashier/history', '/cashier/ledger', '/cashier/profile'];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }
    }

    public function test_stock_manager_permissioned_routes_return_200(): void
    {
        $sm = $this->createUser('STOCK_MANAGER');
        $session = [
            'auth_user' => [
                'id' => $sm->id,
                'name' => $sm->name,
                'role' => 'STOCK_MANAGER',
                'permissions' => [
                    'view_stock_manager_home',
                    'view_stock_manager_action',
                    'view_stock_manager_stock',
                    'view_stock_manager_po',
                    'view_stock_manager_history',
                    'view_stock_manager_products',
                    'view_stock_manager_grades',
                    'view_stock_manager_locations',
                    'admin_dispatch_activity',
                    'admin_categories',
                ],
            ]
        ];

        $routes = [
            '/stock_manager/home',
            '/stock_manager/action',
            '/stock_manager/stock',
            '/stock_manager/po',
            '/stock_manager/history',
            '/stock_manager/products',
            '/stock_manager/grades',
            '/stock_manager/locations',
            '/stock_manager/dispatch-activity',
            '/stock_manager/categories',
        ];
        foreach ($routes as $uri) {
            $response = $this->withSession($session)->get($uri);
            $response->assertStatus(200);
        }

        $actionResponse = $this->withSession($session)->get('/stock_manager/action');
        $actionResponse->assertSee('Stock Action');
        $actionResponse->assertSee('Purchase Orders');
        $actionResponse->assertDontSee('Stock Outward Action');
        $actionResponse->assertDontSee('Stock Purchase Orders');
    }
}
