<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ShipmentStatus;
use App\Enums\VendorOrderStatus;
use App\Enums\VendorStatus;
use App\Models\Address;
use App\Models\BlogPost;
use App\Models\ChatMessage;
use App\Models\Collection;
use App\Models\Conversation;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Audit-only test data: every role/state the audit/full-repair engagement's
 * test matrix needs that DatabaseSeeder/DemoCatalogSeeder don't already
 * provide. Never added to DatabaseSeeder's chain — run manually
 * (`php artisan db:seed --class=AuditSeeder --force`) against a local/test
 * database only. Every created user's password is "password" (the
 * UserFactory default) unless noted otherwise.
 */
class AuditSeeder extends Seeder
{
    public function run(): void
    {
        $this->accounts();
        $this->products();
        $this->orders();
        $this->customerExtras();

        $this->command?->info('Audit test data seeded. See audit/PROGRESS.md for the account list.');
    }

    private function customerExtras(): void
    {
        $customer = User::where('email', 'audit.customer@onemarket247.test')->first();

        Address::factory()->create([
            'addressable_type' => User::class,
            'addressable_id' => $customer->id,
            'country_id' => Country::where('iso2', 'NG')->value('id'),
            'label' => 'Home',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        $conversation = Conversation::factory()->create([
            'vendor_id' => $this->approvedVendor->id,
            'user_id' => $customer->id,
            'subject' => 'Question about Audit In Stock Product',
        ]);
        ChatMessage::factory()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $customer->id,
            'body' => 'Hi, does this ship internationally?',
        ]);
    }

    private function accounts(): void
    {
        User::factory()->create(['name' => 'Audit Customer', 'email' => 'audit.customer@onemarket247.test']);
        User::factory()->unverified()->create(['name' => 'Audit Unverified Customer', 'email' => 'audit.unverified@onemarket247.test']);

        // Approved vendor (primary) — gets a store, products, and orders below.
        $this->approvedVendor = Vendor::factory()->create([
            'user_id' => User::factory()->vendorOwner()->create(['name' => 'Audit Approved Vendor Owner', 'email' => 'audit.vendor.approved@onemarket247.test'])->id,
            'business_name' => 'Audit Approved Store Co.',
        ]);
        $this->approvedStore = Store::factory()->create(['vendor_id' => $this->approvedVendor->id, 'name' => 'Audit Approved Store', 'slug' => 'audit-approved-store']);

        // Second approved vendor, for cross-vendor data-isolation tests.
        $secondVendor = Vendor::factory()->create([
            'user_id' => User::factory()->vendorOwner()->create(['name' => 'Audit Second Vendor Owner', 'email' => 'audit.vendor.second@onemarket247.test'])->id,
            'business_name' => 'Audit Second Store Co.',
        ]);
        Store::factory()->create(['vendor_id' => $secondVendor->id, 'name' => 'Audit Second Store', 'slug' => 'audit-second-store']);

        Vendor::factory()->pending()->create([
            'user_id' => User::factory()->vendorOwner()->create(['name' => 'Audit Pending Vendor Owner', 'email' => 'audit.vendor.pending@onemarket247.test'])->id,
            'business_name' => 'Audit Pending Store Co.',
        ]);

        $rejectedVendor = Vendor::factory()->create([
            'user_id' => User::factory()->vendorOwner()->create(['name' => 'Audit Rejected Vendor Owner', 'email' => 'audit.vendor.rejected@onemarket247.test'])->id,
            'business_name' => 'Audit Rejected Store Co.',
            'status' => VendorStatus::Rejected,
            'is_verified' => false,
            'approved_at' => null,
            'rejection_reason' => 'Audit test data: incomplete documentation.',
        ]);

        $suspendedVendor = Vendor::factory()->suspended()->create([
            'user_id' => User::factory()->vendorOwner()->create(['name' => 'Audit Suspended Vendor Owner', 'email' => 'audit.vendor.suspended@onemarket247.test'])->id,
            'business_name' => 'Audit Suspended Store Co.',
        ]);
        Store::factory()->create(['vendor_id' => $suspendedVendor->id, 'name' => 'Audit Suspended Store', 'slug' => 'audit-suspended-store']);

        $this->adminPresets();
    }

    private function adminPresets(): void
    {
        $presets = ['Catalog Staff', 'Support Staff', 'Finance Staff'];

        foreach ($presets as $preset) {
            $slug = str($preset)->slug()->toString();
            $staff = User::factory()->admin()->create([
                'name' => "Audit {$preset}",
                'email' => "audit.staff.{$slug}@onemarket247.test",
            ]);
            $role = Role::where('name', $preset)->where('guard_name', 'admin')->first();
            if ($role) {
                $staff->assignRole($role);
            }
        }
    }

    private Vendor $approvedVendor;

    private Store $approvedStore;

    private function products(): void
    {
        $warehouse = Warehouse::factory()->create(['vendor_id' => $this->approvedVendor->id, 'name' => 'Audit Warehouse']);

        $this->zeroStockProduct = Product::factory()->create([
            'vendor_id' => $this->approvedVendor->id,
            'name' => 'Audit Zero Stock Product',
            'slug' => 'audit-zero-stock-product',
            'status' => ProductStatus::Published,
            'manage_stock' => true,
        ]);
        WarehouseStock::factory()->create(['product_id' => $this->zeroStockProduct->id, 'warehouse_id' => $warehouse->id, 'on_hand' => 0]);

        $this->lowStockProduct = Product::factory()->create([
            'vendor_id' => $this->approvedVendor->id,
            'name' => 'Audit Low Stock Product',
            'slug' => 'audit-low-stock-product',
            'status' => ProductStatus::Published,
            'manage_stock' => true,
        ]);
        WarehouseStock::factory()->create(['product_id' => $this->lowStockProduct->id, 'warehouse_id' => $warehouse->id, 'on_hand' => 2]);

        $this->variableProduct = Product::factory()->variable()->create([
            'vendor_id' => $this->approvedVendor->id,
            'name' => 'Audit Variable Product (Size/Color)',
            'slug' => 'audit-variable-product-sizecolor',
            'status' => ProductStatus::Published,
        ]);
        $variation = ProductVariation::factory()->create(['product_id' => $this->variableProduct->id, 'sku' => 'AUDIT-VAR-1']);
        WarehouseStock::factory()->forVariation()->create(['product_variation_id' => $variation->id, 'warehouse_id' => $warehouse->id, 'on_hand' => 15]);

        $this->inStockProduct = Product::factory()->create([
            'vendor_id' => $this->approvedVendor->id,
            'name' => 'Audit In Stock Product',
            'slug' => 'audit-in-stock-product',
            'status' => ProductStatus::Published,
            'manage_stock' => true,
        ]);
        WarehouseStock::factory()->create(['product_id' => $this->inStockProduct->id, 'warehouse_id' => $warehouse->id, 'on_hand' => 100]);

        Product::factory()->draft()->create(['vendor_id' => $this->approvedVendor->id, 'name' => 'Audit Draft Product', 'slug' => 'audit-draft-product']);
        Product::factory()->pendingApproval()->create(['vendor_id' => $this->approvedVendor->id, 'name' => 'Audit Pending-Approval Product', 'slug' => 'audit-pending-approval-product']);
        Product::factory()->create([
            'vendor_id' => $this->approvedVendor->id,
            'name' => 'Audit Rejected Product',
            'slug' => 'audit-rejected-product',
            'status' => ProductStatus::Rejected,
        ]);

        $collection = Collection::factory()->create(['name' => 'Audit Collection', 'slug' => 'audit-collection']);
        $collection->products()->attach([$this->inStockProduct->id, $this->lowStockProduct->id]);

        BlogPost::factory()->create(['title' => 'Audit Blog Post', 'slug' => 'audit-blog-post']);
    }

    private Product $zeroStockProduct;

    private Product $lowStockProduct;

    private Product $variableProduct;

    private Product $inStockProduct;

    private function orders(): void
    {
        $customer = User::where('email', 'audit.customer@onemarket247.test')->first();
        $nigeriaId = Country::where('iso2', 'NG')->value('id');
        $ngnId = Currency::where('code', 'NGN')->value('id');

        foreach (OrderStatus::cases() as $status) {
            $order = Order::factory()->create([
                'customer_id' => $customer->id,
                'status' => $status,
                'order_number' => 'AUDIT-'.strtoupper($status->value),
                'shipping_country_id' => $nigeriaId,
                'currency_id' => $ngnId,
            ]);

            $vendorOrder = VendorOrder::factory()->create([
                'order_id' => $order->id,
                'vendor_id' => $this->approvedVendor->id,
                'status' => $this->vendorOrderStatusFor($status),
            ]);

            OrderItem::factory()->create([
                'vendor_order_id' => $vendorOrder->id,
                'product_id' => $this->inStockProduct->id,
                'product_name' => $this->inStockProduct->name,
            ]);

            Payment::factory()->create([
                'order_id' => $order->id,
                'status' => $this->paymentStatusFor($status),
            ]);

            if (in_array($status, [OrderStatus::Processing, OrderStatus::PartiallyDelivered, OrderStatus::Delivered, OrderStatus::Completed], true)) {
                Shipment::factory()->create([
                    'vendor_order_id' => $vendorOrder->id,
                    'status' => $status === OrderStatus::Delivered || $status === OrderStatus::Completed
                        ? ShipmentStatus::Delivered
                        : ShipmentStatus::InTransit,
                ]);
            }
        }
    }

    private function vendorOrderStatusFor(OrderStatus $status): VendorOrderStatus
    {
        return match ($status) {
            OrderStatus::PendingPayment, OrderStatus::PaymentProcessing => VendorOrderStatus::PendingPayment,
            OrderStatus::Paid, OrderStatus::Confirmed => VendorOrderStatus::Confirmed,
            OrderStatus::Processing => VendorOrderStatus::Processing,
            OrderStatus::PartiallyDelivered => VendorOrderStatus::OutForDelivery,
            OrderStatus::Delivered => VendorOrderStatus::Delivered,
            OrderStatus::Completed => VendorOrderStatus::Completed,
            OrderStatus::OnHold => VendorOrderStatus::OnHold,
            OrderStatus::Cancelled, OrderStatus::Failed => VendorOrderStatus::Cancelled,
            OrderStatus::Returned, OrderStatus::PartiallyReturned => VendorOrderStatus::Returned,
            OrderStatus::Refunded, OrderStatus::PartiallyRefunded => VendorOrderStatus::Refunded,
            OrderStatus::Disputed => VendorOrderStatus::Disputed,
        };
    }

    private function paymentStatusFor(OrderStatus $status): PaymentStatus
    {
        return match ($status) {
            OrderStatus::PendingPayment => PaymentStatus::Pending,
            OrderStatus::PaymentProcessing => PaymentStatus::Processing,
            OrderStatus::Failed => PaymentStatus::Failed,
            OrderStatus::Cancelled => PaymentStatus::Cancelled,
            OrderStatus::Refunded => PaymentStatus::Refunded,
            OrderStatus::PartiallyRefunded => PaymentStatus::PartiallyRefunded,
            default => PaymentStatus::Paid,
        };
    }
}
