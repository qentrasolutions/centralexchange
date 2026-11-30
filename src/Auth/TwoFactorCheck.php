<?php

declare(strict_types=1);

namespace CentralExchange\Auth;

enum TwoFactorCheck
{
    case Totp;
    case RecoveryCode;
    case Invalid;
}
