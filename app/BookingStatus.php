<?php

namespace App;

enum BookingStatus: string
{
    case Pending = 'pendiente';
    case Accepted = 'aceptada';
    case Rejected = 'rechazada';
    case Cancelled = 'cancelada';
    case InProgress = 'en_curso';
    case Completed = 'completada';
}
