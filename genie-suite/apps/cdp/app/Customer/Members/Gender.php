<?php

namespace App\Customer\Members;

enum Gender: string
{
    case Female = 'female';
    case Male = 'male';
    case Other = 'other';
}
