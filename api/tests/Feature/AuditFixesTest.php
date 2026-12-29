<?php

namespace Tests\Feature;

use App\Enums\ModelStatus;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_made_to_order_expedition_does_not_decrement_stock_below_zero(): void
    {
        $staff = User::factory()->create(['status' => ModelStatus::Active->value]);
        $staff->assignRole(Role::findOrCreate('super-admin', 'web'));

        $product = Product::create([
            'name' => 'Obecná zástava',
            'code' => 'OZ-01',
            'published' => true,
            'made_to_order' => true,
            'vat' => 23,
        ]);
        $variant = $product->variants()->create([
            'code' => 'OZ-01-STD',
            'name' => '100 × 150 cm',
            'price' => 50,
            'quantity' => 0,
            'published' => true,
            'is_default' => true,
            'min_order' => 1,
        ]);
        $customer = Customer::create(['company' => 'Obec Test', 'postcode' => '01001', 'city' => 'Žilina']);
        $order = Order::create(['customer_id' => $customer->id, 'user_id' => $staff->id]);
        $item = $order->orderProducts()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 5,
            'price' => 50,
            'total' => 250,
        ]);

        app(ShippingService::class)->create($order, [['order_product_id' => $item->id, 'quantity' => 5]]);

        $this->assertSame(0, (int) $variant->fresh()->quantity);
    }

    public function test_partial_storno_reduces_totals_and_empty_order_is_not_storned(): void
    {
        $customer = Customer::create(['company' => 'Obec Test', 'postcode' => '01001', 'city' => 'Žilina']);
        $emptyOrder = Order::create(['customer_id' => $customer->id]);
        $this->assertFalse($emptyOrder->load('orderProducts')->isStorned());

        $product = Product::create(['name' => 'Vlajka SR', 'code' => 'VSR-1', 'published' => true, 'vat' => 23]);
        $order = Order::create(['customer_id' => $customer->id, 'shipping_price' => 5]);
        $order->orderProducts()->create([
            'product_id' => $product->id,
            'quantity' => 10,
            'storno' => 4,
            'price' => 50,
            'total' => 500,
        ]);
        $order->load('orderProducts.product');

        $this->assertSame(300.0, $order->priceSum());
        $this->assertSame(305.0, $order->grandTotal());
        $this->assertFalse($order->isStorned());
    }

    public function test_internal_note_is_hidden_from_portal_customer_and_editable_by_staff(): void
    {
        $customer = Customer::create(['company' => 'Firma Test', 'postcode' => '01001', 'city' => 'Žilina']);
        $portalUser = User::factory()->create(['customer_id' => $customer->id, 'status' => ModelStatus::Active->value]);
        $staff = User::factory()->create(['status' => ModelStatus::Active->value]);
        $staff->assignRole(Role::findOrCreate('super-admin', 'web'));

        $order = Order::create([
            'customer_id' => $customer->id,
            'user_id' => $portalUser->id,
            'internal_note' => 'Tajná poznámka obsluhy',
        ]);

        Sanctum::actingAs($portalUser);
        $this->getJson('/api/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('internal_note', null);

        Sanctum::actingAs($staff);
        $this->putJson('/api/orders/'.$order->id, [
            'internal_note' => 'Aktualizovaná poznámka',
            'notify_customer' => false,
        ])->assertOk()->assertJsonPath('data.internal_note', 'Aktualizovaná poznámka');
    }

    public function test_customer_order_number_is_saved_in_checkout_and_returned_in_order_details(): void
    {
        $product = Product::create(['name' => 'Vlajka', 'code' => 'VLJ-1', 'published' => true, 'vat' => 23]);
        $variant = $product->variants()->create(['code' => 'VLJ-1-A', 'price' => 20, 'published' => true, 'is_default' => true, 'min_order' => 1]);
        $shipping = ShippingMethod::create(['name' => 'Kuriér', 'price' => 4, 'active' => true]);

        $response = $this->postCheckout([
            'shipping_method_id' => $shipping->id,
            'customer_order_number' => 'OBJ-2027/99',
            'customer' => [
                'company' => 'Obec Test',
                'name' => 'Ján Novák',
                'email' => 'obec@example.test',
                'phone' => '0905123456',
                'street' => 'Hlavná 1',
                'city' => 'Bratislava',
                'postcode' => '82107',
            ],
            'orderProducts' => [['id' => $product->id, 'variant_id' => $variant->id, 'input_order' => 1]],
        ])->assertOk();

        $uuid = $response->json('uuid');
        $this->getJson('/api/public-orders/'.$uuid)
            ->assertOk()
            ->assertJsonPath('data.customer_order_number', 'OBJ-2027/99');
    }

    public function test_omnibus_lowest_price_30d_is_exposed_for_discounted_variant(): void
    {
        $product = Product::create(['name' => 'Vlajka Akcia', 'code' => 'VLA-1', 'published' => true, 'vat' => 23]);
        $variant = $product->variants()->create(['code' => 'VLA-1-A', 'price' => 30, 'published' => true, 'is_default' => true, 'min_order' => 1]);
        $variant->update(['sale_price' => 24]);

        $this->getJson('/api/homes/'.$product->id)
            ->assertOk()
            ->assertJsonPath('variants.0.lowest_price_30d', 30);
    }

    public function test_personal_coupon_rejects_other_email_and_regular_admin_cannot_manage_global_settings(): void
    {
        Coupon::create([
            'code' => 'OSOBNY10',
            'type' => 'percent',
            'value' => 10,
            'email' => 'owner@example.test',
            'active' => true,
        ]);

        $this->postJson('/api/coupons/validate', [
            'code' => 'OSOBNY10',
            'cart_total' => 100,
            'email' => 'other@example.test',
        ])->assertStatus(422);

        $this->postJson('/api/coupons/validate', [
            'code' => 'OSOBNY10',
            'cart_total' => 100,
            'email' => 'owner@example.test',
        ])->assertOk();

        $admin = User::factory()->create(['status' => ModelStatus::Active->value]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/coupons')->assertForbidden();
        $this->getJson('/api/admin/shipping-methods')->assertForbidden();
        $this->getJson('/api/admin/payment-methods')->assertForbidden();
        $this->getJson('/api/admin/coupon-settings')->assertForbidden();
    }
}
