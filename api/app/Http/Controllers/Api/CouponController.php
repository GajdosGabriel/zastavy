<?php

namespace App\Http\Controllers\Api;

use App\Models\Coupon;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function validate(Request $request)
    {
        $request->validate([
            'code'       => 'required|string',
            'cart_total' => 'required|numeric|min:0',
            'email'      => 'nullable|email|max:150',
        ]);

        $coupon = Coupon::where('code', strtoupper($request->code))->first();

        if (! $coupon) {
            return response()->json(['message' => 'Kupón neexistuje.'], 404);
        }

        if (filled($coupon->email) && $request->filled('email') && mb_strtolower(trim($coupon->email)) !== mb_strtolower(trim((string) $request->email))) {
            return response()->json(['message' => 'Tento zľavový kupón je viazaný na inú e-mailovú adresu.'], 422);
        }

        if (! $coupon->isValid((float) $request->cart_total, $request->input('email'))) {
            return response()->json(['message' => 'Kupón nie je platný alebo nespĺňa podmienky.'], 422);
        }

        return response()->json([
            'data' => [
                'id'       => $coupon->id,
                'code'     => $coupon->code,
                'type'     => $coupon->type,
                'value'    => $coupon->value,
                'discount' => $coupon->calculateDiscount((float) $request->cart_total),
            ],
        ]);
    }
}
