<?php

namespace App\Models;

class VisaCardHolder extends CompanyModel
{
    protected $fillable = [
        'national_id',
        'phone',
        'name',
        'identity',
    ];
}
