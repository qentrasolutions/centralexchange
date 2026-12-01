<?php

declare(strict_types=1);

namespace Cenx\Auth;

enum TwoFactorCheck
{
    case Totp;
    case RecoveryCode;
    case Invalid;
}
