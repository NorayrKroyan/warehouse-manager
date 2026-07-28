<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
class BusinessCustomer extends Model
{
 protected $fillable=['company_id','code','name','contact_person','email','phone','address','active'];
 protected function casts():array{return ['active'=>'boolean'];}
 public function company():BelongsTo{return $this->belongsTo(Company::class);}
 public function location():HasOne{return $this->hasOne(StockLocation::class);}
}
