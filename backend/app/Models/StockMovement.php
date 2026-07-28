<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
class StockMovement extends Model
{
 protected $fillable=['company_id','product_id','source_location_id','destination_location_id','quantity','type','reference_type','reference_id','moved_at','created_by','notes'];
 protected function casts():array{return ['quantity'=>'decimal:3','moved_at'=>'datetime'];}
 public function product():BelongsTo{return $this->belongsTo(Product::class);}
 public function source():BelongsTo{return $this->belongsTo(StockLocation::class,'source_location_id');}
 public function destination():BelongsTo{return $this->belongsTo(StockLocation::class,'destination_location_id');}
 public function creator():BelongsTo{return $this->belongsTo(User::class,'created_by');}
 public function reference():MorphTo{return $this->morphTo();}
}
