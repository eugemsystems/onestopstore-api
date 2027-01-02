<?php

namespace App\Support;

use App\Enums\RoleEnum;

class AccessGuard
{
    /** Staff = has a role other than customer or vendor. Fails closed. */
    public static function isStaff($user): bool
    {
        return $user !== null
            && $user->getRoleNames()->diff([RoleEnum::CONSUMER, RoleEnum::VENDOR])->isNotEmpty();
    }

    public static function isVendor($user): bool
    {
        return $user !== null && $user->getRoleNames()->contains(RoleEnum::VENDOR);
    }
}
