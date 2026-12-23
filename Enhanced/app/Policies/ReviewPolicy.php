<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    /** Your own review, or any review for a moderator or admin. */
    public function delete(User $user, Review $review): bool
    {
        return $user->id === (int) $review->user_id || $user->may('review.delete');
    }
}
