<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'consumer_id',
        'rider_id',
        'status',
        'total_amount',
        'payment_method',
        'delivery_address',
        'delivery_fee',
        'payment_expiry',
        'qr_code_url',
        'proof_of_payment_path',
        'proof_reference',
        'refund_status',
        'refund_reason',
        'refund_evidence',
        'quality_fee',
        'quality_fee_applies',
        'user_delivery_fee',
        'rating',            // NEW
        'feedback_comment',  // NEW
        'note_to_seller', // NEW
        'delivery_instructions', // NEW
    ];
}
