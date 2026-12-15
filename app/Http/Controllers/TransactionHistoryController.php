<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TransactionHistoryController extends Controller
{
    public function show(Request $request, int $transaction): View
    {
        $record = $request->user()->transactions()->with('category')->findOrFail($transaction);
        Gate::authorize('view', $record);

        return view('history.show', ['transaction' => $record]);
    }
}
