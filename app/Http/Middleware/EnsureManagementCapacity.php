<?php

namespace App\Http\Middleware;

use App\Models\Apartment;
use App\Support\ManagementCapacity;
use Closure;
use Illuminate\Http\Request;

class EnsureManagementCapacity
{
    public function handle(Request $request, Closure $next)
    {
        $apartment = $request->route('apartment');
        if ($request->user() && $apartment && ! $request->routeIs('admin.*', 'subscriber.apartments.show', 'subscriber.apartments.plus-trial')) {
            $apartment = $apartment instanceof Apartment ? $apartment : Apartment::find($apartment);
            if ($apartment && ! app(ManagementCapacity::class)->allows($request->user(), $apartment)) {
                abort(403, 'Bu apartmanın Plus kullanım süresi sona erdi. Abone Panelinden aboneliğini yenileyin.');
            }
        }
        return $next($request);
    }
}
