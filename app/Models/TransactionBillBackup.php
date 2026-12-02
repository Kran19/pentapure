<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionBillBackup extends Model
{
    protected $table = 'transaction_bill_backups';

    protected $fillable = [
        'transaction_bill_id',
        'transaction_id',
        'file_path',
        'file_name',
        'mime_type',
        'file_base64',
    ];
}
