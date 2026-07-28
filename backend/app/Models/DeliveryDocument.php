<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class DeliveryDocument extends Model
{
 protected $fillable=['delivery_id','type','document_number','file_path','original_name','mime_type','file_size','uploaded_by'];
 public function delivery():BelongsTo{return $this->belongsTo(Delivery::class);}
 public function uploader():BelongsTo{return $this->belongsTo(User::class,'uploaded_by');}
}
