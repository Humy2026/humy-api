<?php

namespace App;

enum UserRole: string
{
    case Customer = 'customer';
    case Carer = 'carer';
    case Admin = 'admin';
}
