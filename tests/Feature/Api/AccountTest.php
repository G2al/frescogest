<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\TaxRate;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Services\Customers\CustomerAccountService;
use App\Services\Documents\CreateDeliveryDocumentService;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Richiesta di Antonio: dare anche ai clienti un'area online dove vedono quanto
 * stanno spendendo e possono scaricare le loro bolle, senza bisogno di stamparle.
 */
class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_only_their_own_spending_and_deliveries(): void
    {
        [$owner, $product] = $this->customerAndProduct();
        $other = $this->customerOnly();
        Company::create([
            'business_name' => 'Il Paradiso della Frutta di Castaldo Mariarosaria',
            'vat_number' => '02396610186',
            'active' => true,
        ]);
        $admin = User::factory()->create(['active' => true, 'can_access_panel' => true]);

        $order = Order::create([
            'customer_id' => $owner->customer->id,
            'order_number' => 'IPF-000001',
            'status' => OrderStatus::Paid,
            'requested_at' => now(),
            'paid_at' => now(),
            'total_net' => 10,
            'total_tax' => 0.4,
            'total_gross' => 10.4,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price_net' => 5,
            'tax_percentage' => 4,
            'line_net' => 10,
            'line_tax' => 0.4,
            'line_gross' => 10.4,
            'unit_of_measure_name' => 'Chilogrammi',
            'unit_of_measure_symbol' => 'kg',
        ]);
        app(CreateDeliveryDocumentService::class)->create($order, $admin, ['issued_at' => now()]);

        $otherOrder = Order::create([
            'customer_id' => $other->customer->id,
            'order_number' => 'IPF-000002',
            'status' => OrderStatus::Paid,
            'requested_at' => now(),
            'paid_at' => now(),
            'total_net' => 999,
            'total_tax' => 39.96,
            'total_gross' => 1038.96,
        ]);

        $response = $this->actingAs($owner, 'customer')
            ->getJson('/api/v1/account/report?period=month&date='.now()->toDateString())
            ->assertOk();

        $response->assertJsonPath('data.summary.purchases_gross', 10.4);
        $response->assertJsonPath('data.summary.deliveries_count', 1);
        $response->assertJsonPath('data.products.0.name', 'Pomodori');
        $response->assertJsonCount(1, 'data.deliveries');
        $this->assertSame('IPF-000001', $order->fresh()->order_number);
        $this->assertSame('999.00', $otherOrder->fresh()->total_net);
    }

    public function test_customer_can_download_their_own_delivery_document_but_not_someone_elses(): void
    {
        [$owner, $product] = $this->customerAndProduct();
        $other = $this->customerOnly();
        Company::create([
            'business_name' => 'Il Paradiso della Frutta di Castaldo Mariarosaria',
            'vat_number' => '02396610186',
            'active' => true,
        ]);
        $admin = User::factory()->create(['active' => true, 'can_access_panel' => true]);

        $order = Order::create([
            'customer_id' => $owner->customer->id,
            'order_number' => 'IPF-000001',
            'status' => OrderStatus::Confirmed,
            'requested_at' => now(),
            'total_net' => 10,
            'total_tax' => 0.4,
            'total_gross' => 10.4,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price_net' => 5,
            'tax_percentage' => 4,
            'line_net' => 10,
            'line_tax' => 0.4,
            'line_gross' => 10.4,
            'unit_of_measure_name' => 'Chilogrammi',
            'unit_of_measure_symbol' => 'kg',
        ]);
        $document = app(CreateDeliveryDocumentService::class)->create($order, $admin, ['issued_at' => now()]);

        $this->actingAs($owner, 'customer')
            ->get("/api/v1/account/deliveries/{$document->id}")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($other, 'customer')
            ->get("/api/v1/account/deliveries/{$document->id}")
            ->assertForbidden();
    }

    public function test_admin_can_set_up_and_reset_a_customer_login(): void
    {
        $customer = Customer::factory()->create(['email' => 'cliente@example.com']);

        $service = app(CustomerAccountService::class);
        $service->sync($customer, [
            'account_email' => 'Cliente.Login@Example.com',
            'account_password' => 'password123',
            'account_active' => true,
        ]);

        $customer->refresh();
        $this->assertNotNull($customer->user_id);
        $this->assertSame('cliente.login@example.com', $customer->user->email);
        $this->assertTrue($customer->user->active);
        $this->assertFalse($customer->user->can_access_panel);
        $this->assertSame('customer', $customer->user->panel_role);
        $this->assertTrue(Hash::check('password123', $customer->user->password));

        // Senza una nuova password, quella attuale resta invariata.
        $previousHash = $customer->user->password;
        $service->sync($customer, [
            'account_email' => 'cliente.login@example.com',
            'account_password' => '',
            'account_active' => false,
        ]);
        $customer->refresh();
        $this->assertSame($previousHash, $customer->user->password);
        $this->assertFalse($customer->user->active);
    }

    public function test_reset_customer_password_is_hashed_and_works_for_storefront_login(): void
    {
        $customer = $this->customerOnly()->customer;

        app(CustomerAccountService::class)->sync($customer, [
            'account_email' => $customer->user->email,
            'account_password' => 'new-customer-password',
            'account_active' => true,
        ]);

        $user = $customer->fresh()->user;
        $this->assertTrue(Hash::check('new-customer-password', $user->password));

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'new-customer-password',
        ])->assertOk()->assertJsonPath('data.id', $user->id);

        $this->getJson('/api/v1/account/report')->assertOk();
        $this->assertFalse($user->canAccessPanel(Panel::make()->id('admin')));
    }

    public function test_customer_without_an_account_email_is_left_without_a_login(): void
    {
        $customer = Customer::factory()->create();

        app(CustomerAccountService::class)->sync($customer, []);

        $this->assertNull($customer->fresh()->user_id);
    }

    public function test_reset_repairs_a_previously_unhashed_customer_password(): void
    {
        $customer = $this->customerOnly()->customer;
        DB::table('users')->where('id', $customer->user_id)->update([
            'password' => 'previously-unhashed-password',
        ]);

        app(CustomerAccountService::class)->sync($customer, [
            'account_email' => $customer->user->email,
            'account_password' => 'replacement-password',
        ]);

        $this->assertTrue(Hash::check('replacement-password', $customer->fresh()->user->password));
        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->user->email,
            'password' => 'replacement-password',
        ])->assertOk();
    }

    private function customerOnly(): User
    {
        $user = User::factory()->create(['active' => true]);
        Customer::factory()->create(['user_id' => $user->id]);

        return $user->load('customer');
    }

    private function customerAndProduct(): array
    {
        $user = $this->customerOnly();
        $category = ProductCategory::create(['name' => 'Verdura', 'slug' => uniqid('verdura-'), 'active' => true, 'is_public' => true, 'auto_markup_enabled' => true]);
        $tax = TaxRate::create(['name' => 'IVA 4%', 'percentage' => 4, 'active' => true]);
        $unit = UnitOfMeasure::create(['name' => 'Chilogrammi', 'symbol' => 'kg', 'active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'tax_rate_id' => $tax->id, 'default_unit_of_measure_id' => $unit->id, 'name' => 'Pomodori', 'slug' => uniqid('pomodori-'), 'purchase_cost_per_unit' => 2.10, 'markup_percentage' => 100, 'active' => true]);

        return [$user, $product];
    }
}
