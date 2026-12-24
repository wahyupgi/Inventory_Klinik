<?php

namespace App\Policies;

use App\Enums\DocumentStatus;
use App\Models\GoodsIssue;
use App\Models\User;

class GoodsIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('goods_issues.view');
    }

    public function view(User $user, GoodsIssue $issue): bool
    {
        return $user->can('goods_issues.view');
    }

    public function create(User $user): bool
    {
        return $user->can('goods_issues.create');
    }

    public function update(User $user, GoodsIssue $issue): bool
    {
        if (! $user->can('goods_issues.create')) {
            return false;
        }

        return $issue->status === DocumentStatus::DRAFT
            || ($issue->status === DocumentStatus::POSTED && $user->can('goods_issues.reverse'));
    }

    public function delete(User $user, GoodsIssue $issue): bool
    {
        if (! $user->can('goods_issues.create')) {
            return false;
        }

        return in_array($issue->status, [DocumentStatus::DRAFT, DocumentStatus::REVERSED, DocumentStatus::CANCELLED], true)
            || ($issue->status === DocumentStatus::POSTED && $user->can('goods_issues.reverse'));
    }

    public function post(User $user, GoodsIssue $issue): bool
    {
        return $user->can('goods_issues.post') && $issue->status === DocumentStatus::DRAFT;
    }

    public function reverse(User $user, GoodsIssue $issue): bool
    {
        return $user->can('goods_issues.reverse') && $issue->status === DocumentStatus::POSTED;
    }
}
