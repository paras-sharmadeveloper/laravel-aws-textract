<?php

namespace App\Models\MerchantApplication;

use Illuminate\Database\Eloquent\Model;

class ApplicationFile extends Model
{
    protected $table = 'merchant_application_files';

    protected $fillable = ['merchant_application_id', 'field', 's3_key', 'original_name', 'size', 'uploaded_by'];

    protected $hidden = ['s3_key'];

    public function application()
    {
        return $this->belongsTo(Application::class, 'merchant_application_id');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576
            ? round($this->size / 1048576, 1) . ' MB'
            : max(1, (int) round($this->size / 1024)) . ' KB';
    }
}
