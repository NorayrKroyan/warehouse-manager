<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Delivery extends Model
{
 protected $fillable=['company_id','delivery_number','business_customer_id','driver_id','source_location_id','driver_location_id','status','planned_at','loaded_at','delivered_at','notes','created_by'];
 protected function casts():array{return ['planned_at'=>'datetime','loaded_at'=>'datetime','delivered_at'=>'datetime'];}
 public function customer():BelongsTo{return $this->belongsTo(BusinessCustomer::class,'business_customer_id');}
 public function driver():BelongsTo{return $this->belongsTo(User::class,'driver_id');}
 public function sourceLocation():BelongsTo{return $this->belongsTo(StockLocation::class,'source_location_id');}
 public function driverLocation():BelongsTo{return $this->belongsTo(StockLocation::class,'driver_location_id');}
 public function items():HasMany{return $this->hasMany(DeliveryItem::class);}
 public function documents():HasMany{return $this->hasMany(DeliveryDocument::class);}
 public function movements():HasMany{return $this->hasMany(StockMovement::class,'reference_id')->where('reference_type',self::class);}
}
