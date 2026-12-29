<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    private function authorizeSuperAdmin(): void
    {
        abort_unless(request()->user()?->hasRole('super-admin'), 403);
    }

    public function index()
    {
        $this->authorizeSuperAdmin();

        return response()->json([
            'data'    => Coupon::latest()->get(),
            'trashed' => Coupon::onlyTrashed()->latest()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperAdmin();

        $data = $request->validate([
            'code'            => 'required|string|max:50|unique:coupons,code',
            'type'            => 'required|in:percent,fixed',
            // Percentuálna zľava nad 100 % by zo súčtu košíka spravila zápornú sumu.
            'value'           => ['required', 'numeric', 'min:0', Rule::when($request->input('type') === 'percent', ['max:100'])],
            'min_order_price' => 'nullable|numeric|min:0',
            'usage_limit'     => 'nullable|integer|min:1',
            'valid_from'      => 'nullable|date',
            'valid_to'        => 'nullable|date|after_or_equal:valid_from',
            'active'          => 'boolean',
        ]);

        $data['code'] = strtoupper($data['code']);

        return response()->json(['data' => Coupon::create($data)], 201);
    }

    public function update(Request $request, Coupon $coupon)
    {
        $this->authorizeSuperAdmin();

        $data = $request->validate([
            'code'            => 'required|string|max:50|unique:coupons,code,' . $coupon->id,
            'type'            => 'required|in:percent,fixed',
            // Percentuálna zľava nad 100 % by zo súčtu košíka spravila zápornú sumu.
            'value'           => ['required', 'numeric', 'min:0', Rule::when($request->input('type') === 'percent', ['max:100'])],
            'min_order_price' => 'nullable|numeric|min:0',
            'usage_limit'     => 'nullable|integer|min:1',
            'valid_from'      => 'nullable|date',
            'valid_to'        => 'nullable|date|after_or_equal:valid_from',
            'active'          => 'boolean',
        ]);

        $data['code'] = strtoupper($data['code']);
        $coupon->update($data);

        return response()->json(['data' => $coupon]);
    }

    public function destroy(Coupon $coupon)
    {
        $this->authorizeSuperAdmin();

        $coupon->delete();

        return response()->json(null, 204);
    }

    public function restore(int $id)
    {
        $this->authorizeSuperAdmin();

        $coupon = Coupon::onlyTrashed()->findOrFail($id);
        $coupon->restore();

        return response()->json(['data' => $coupon]);
    }
}
