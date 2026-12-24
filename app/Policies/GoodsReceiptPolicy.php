<?php

namespace App\Policies;

use App\Enums\DocumentStatus;
use App\Models\GoodsReceipt;
use App\Models\User;

class GoodsReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('goods_receipts.view');
    }

    public function view(User $user, GoodsReceipt $receipt): bool
    {
        return $user->can('goods_receipts.view');
    }

    public function create(User $user): bool
    {
        return $user->can('goods_receipts.create');
    }

    public function update(User $user, GoodsReceipt $receipt): bool
    {
        if (! $user->can('goods_receipts.create')) {
            return false;
        }

        return $receipt->status === DocumentStatus::DRAFT
            || ($receipt->status === DocumentStatus::POSTED && $user->can('goods_receipts.reverse'));
    }

    public function delete(User $user, GoodsReceipt $receipt): bool
    {
        if (! $user->can('goods_receipts.create')) {
            return false;
        }

        return in_array($receipt->status, [DocumentStatus::DRAFT, DocumentStatus::REVERSED, DocumentStatus::CANCELLED], true)
            || ($receipt->status === DocumentStatus::POSTED && $user->can('goods_receipts.reverse'));
    }

    public function post(User $user, GoodsReceipt $receipt): bool
    {
        return $user->can('goods_receipts.post') && $receipt->status === DocumentStatus::DRAFT;
    }

    public function reverse(User $user, GoodsReceipt $receipt): bool
    {
        return $user->can('goods_receipts.reverse') && $receipt->status === DocumentStatus::POSTED;
    }
}
