<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\WalletResource;
use App\Http\Resources\WalletTransactionResource;
use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class WalletController extends Controller
{
    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $wallet = $wallets->walletFor($user)->load([
            'transactions' => fn ($query) => $query->latest('id')->limit(20),
        ]);

        return response()->json(['data' => new WalletResource($wallet)]);
    }

    public function transactions(Request $request, WalletService $wallets): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return WalletTransactionResource::collection(
            $wallets->walletFor($user)->transactions()->latest('id')->paginate(perPage: 20),
        );
    }
}
