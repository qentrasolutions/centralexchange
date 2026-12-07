<?php

declare(strict_types=1);

namespace Tx9\Auth;

enum TwoFactorCheck
{
    case Totp;
    case RecoveryCode;
    case Invalid;
}
