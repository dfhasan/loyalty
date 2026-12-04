<?php

namespace App\Enums;

enum TransactionType: string
{
    case Stamp = 'stamp';
    case RewardIssued = 'reward_issued';
    case RewardRedeemed = 'reward_redeemed';
    case Adjustment = 'adjustment';
    case Void = 'void';
}
