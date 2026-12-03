<?php

namespace App\Support;

use App\Models\Business;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

final class BusinessContext
{
    protected ?Business $business = null;

    protected bool $resolved = false;

    /**
     * Get the business selected for the current request.
     */
    public function current(): ?Business
    {
        if (! $this->resolved) {
            $this->resolved = true;

            $id = session('current_business_id');

            if ($id !== null && Auth::check()) {
                $this->business = Business::query()
                    ->accessibleBy(Auth::user())
                    ->whereKey($id)
                    ->first();
            }
        }

        return $this->business;
    }

    /**
     * Get the selected business identifier.
     */
    public function id(): ?int
    {
        return $this->current()?->id;
    }

    /**
     * Set the business for the current request.
     */
    public function set(?Business $business): void
    {
        $this->business = $business;
        $this->resolved = true;
    }

    /**
     * Forget the resolved business.
     */
    public function clear(): void
    {
        $this->business = null;
        $this->resolved = false;
    }

    /**
     * Scope a query to the selected business when one is active.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query, string $column = 'business_id'): Builder
    {
        $businessId = $this->id();

        return $businessId === null
            ? $query
            : $query->where($column, $businessId);
    }
}
