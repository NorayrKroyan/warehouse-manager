<?php
namespace App\Services;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class InventoryService
{
 public function move(int $companyId,Product $product,?StockLocation $source,?StockLocation $destination,float $quantity,string $type,User $actor,?Model $reference=null,?string $notes=null):StockMovement
 {
  if($quantity<=0) throw ValidationException::withMessages(['quantity'=>'Quantity must be greater than zero.']);
  if(!$source && !$destination) throw ValidationException::withMessages(['location'=>'A source or destination location is required.']);
  foreach(array_filter([$source,$destination]) as $location){
   if((int)$location->company_id!==$companyId) throw ValidationException::withMessages(['location'=>'The location belongs to another company.']);
  }
  if((int)$product->company_id!==$companyId) throw ValidationException::withMessages(['product'=>'The product belongs to another company.']);
  return DB::transaction(function()use($companyId,$product,$source,$destination,$quantity,$type,$actor,$reference,$notes){
   if($source){
    $sourceBalance=StockBalance::query()->where(['company_id'=>$companyId,'product_id'=>$product->id,'stock_location_id'=>$source->id])->lockForUpdate()->first();
    if(!$sourceBalance || (float)$sourceBalance->quantity<$quantity){
     throw ValidationException::withMessages(['quantity'=>sprintf('Insufficient stock. Available: %.3f %s.',(float)($sourceBalance?->quantity ?? 0),$product->unit)]);
    }
    $sourceBalance->decrement('quantity',$quantity);
   }
   if($destination){
    $destinationBalance=StockBalance::query()->where(['company_id'=>$companyId,'product_id'=>$product->id,'stock_location_id'=>$destination->id])->lockForUpdate()->first();
    if(!$destinationBalance){
     $destinationBalance=StockBalance::create(['company_id'=>$companyId,'product_id'=>$product->id,'stock_location_id'=>$destination->id,'quantity'=>0,'reserved_quantity'=>0]);
    }
    $destinationBalance->increment('quantity',$quantity);
   }
   return StockMovement::create([
    'company_id'=>$companyId,'product_id'=>$product->id,'source_location_id'=>$source?->id,'destination_location_id'=>$destination?->id,
    'quantity'=>$quantity,'type'=>$type,'reference_type'=>$reference?->getMorphClass(),'reference_id'=>$reference?->getKey(),
    'moved_at'=>now(),'created_by'=>$actor->id,'notes'=>$notes,
   ]);
  });
 }
 public function adjust(int $companyId,Product $product,StockLocation $location,float $quantity,string $direction,User $actor,?string $notes=null):StockMovement
 {
  return $direction==='in'
   ? $this->move($companyId,$product,null,$location,$quantity,'adjustment_in',$actor,null,$notes)
   : $this->move($companyId,$product,$location,null,$quantity,'adjustment_out',$actor,null,$notes);
 }
}
