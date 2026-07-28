<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class StockLocation extends Model
{
 protected $fillable=['company_id','business_customer_id','user_id','code','name','type','is_main','active'];
 protected function casts():array{return ['is_main'=>'boolean','active'=>'boolean'];}
 public function company():BelongsTo{return $this->belongsTo(Company::class);}
 public function customer():BelongsTo{return $this->belongsTo(BusinessCustomer::class,'business_customer_id');}
 public function user():BelongsTo{return $this->belongsTo(User::class);}
 public function balances():HasMany{return $this->hasMany(StockBalance::class);}
}
