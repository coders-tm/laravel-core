<?php

namespace Coderstm\Http\Controllers;

use Coderstm\Services\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PaymentMethodController extends Controller
{
    /**
     * Display a listing of the configured payment providers.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        $providers = PaymentProvider::all();

        if ($request->boolean('enabled')) {
            $providers = $providers->filter(fn ($method) => $method->enabled);
        }

        if ($request->boolean('disabled')) {
            $providers = $providers->filter(fn ($method) => ! $method->enabled);
        }

        if ($request->boolean('manual')) {
            $providers = $providers->filter(fn ($method) => $method->provider === PaymentProvider::MANUAL);
        }

        return response()->json(
            $providers->sortBy(fn ($method) => $method->order ?? 99)->values(),
            200
        );
    }

    /**
     * Display the specified provider configuration.
     *
     * @return Response
     */
    public function show(string $provider)
    {
        $method = PaymentProvider::findProvider($provider);

        abort_if(! $method, 404);

        return response()->json($method, 200);
    }
}
