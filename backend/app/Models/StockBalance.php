<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StockBalance extends Model
{
 protected $fillable=['company_id','product_id','stock_location_id','quantity','reserved_quantity'];
 protected function casts():array{return ['quantity'=>'decimal:3','reserved_quantity'=>'decimal:3'];}
 public function product():BelongsTo{return $this->belongsTo(Product::class);}
 public function location():BelongsTo{return $this->belongsTo(StockLocation::class,'stock_location_id');}
}
