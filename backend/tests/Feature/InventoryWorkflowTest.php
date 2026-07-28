<?php
namespace Tests\Feature;
use App\Models\BusinessCustomer;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class InventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;
    public function test_delivery_moves_stock_from_warehouse_to_driver_to_customer(): void
    {
        $company=Company::create(['name'=>'Demo','slug'=>'demo','status'=>'active']);
        $admin=User::create(['company_id'=>$company->id,'name'=>'Admin','email'=>'admin@demo.test','password'=>'password','role'=>'company_admin','status'=>'active']);
        $driver=User::create(['company_id'=>$company->id,'name'=>'Driver','email'=>'driver@demo.test','password'=>'password','role'=>'driver','status'=>'active']);
        $warehouse=StockLocation::create(['company_id'=>$company->id,'code'=>'MAIN','name'=>'Main','type'=>'warehouse','is_main'=>true]);
        $driverLocation=StockLocation::create(['company_id'=>$company->id,'user_id'=>$driver->id,'code'=>'DRV','name'=>'Truck','type'=>'driver']);
        $customer=BusinessCustomer::create(['company_id'=>$company->id,'code'=>'C1','name'=>'Customer One']);
        $product=Product::create(['company_id'=>$company->id,'sku'=>'P1','name'=>'Product','unit'=>'pcs']);
        app(InventoryService::class)->adjust($company->id,$product,$warehouse,100,'in',$admin,'Opening stock');
        $delivery=Delivery::create(['company_id'=>$company->id,'delivery_number'=>'DLV-1','business_customer_id'=>$customer->id,'driver_id'=>$driver->id,'source_location_id'=>$warehouse->id,'driver_location_id'=>$driverLocation->id,'created_by'=>$admin->id]);
        $delivery->items()->create(['product_id'=>$product->id,'quantity'=>25]);
        app(DeliveryService::class)->load($delivery,$admin);
        $this->assertDatabaseHas('stock_balances',['stock_location_id'=>$warehouse->id,'quantity'=>75]);
        app(DeliveryService::class)->deliver($delivery->fresh(),$driver);
        $this->assertDatabaseHas('deliveries',['id'=>$delivery->id,'status'=>'delivered']);
        $this->assertDatabaseHas('stock_balances',['stock_location_id'=>$driverLocation->id,'quantity'=>0]);
        $this->assertDatabaseHas('stock_balances',['product_id'=>$product->id,'quantity'=>25]);
    }
}
