<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdateMinerPoolRequest;
use App\Models\Miner;
use App\Models\PoolChangeLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        // Only the current user's miners and their own audit entries are ever shown.
        $logs = PoolChangeLog::where('user_id', $user->id);

        return view('miners.index', [
            'miners' => $user->miners()->latest()->get(),
            'recentChanges' => (clone $logs)->with('miner')->latest('id')->take(8)->get(),
            'changesToday' => (clone $logs)->where('created_at', '>=', now()->subDay())->count(),
        ]);
    }

    public function store(StoreMinerRequest $request): RedirectResponse
    {
        // Created through the relation, so user_id is the logged-in user, never request input.
        $request->user()->miners()->create($request->validated());

        return redirect()->route('miners.index')->with('status', 'Miner added.');
    }

    public function updatePool(UpdateMinerPoolRequest $request, Miner $miner): RedirectResponse
    {
        // Authorization (owner only) already ran in UpdateMinerPoolRequest::authorize().
        $newUrl = $request->validated('pool_url');
        $oldUrl = $miner->pool_url;

        if ($newUrl === $oldUrl) {
            return redirect()->route('miners.index')->with('status', 'Pool URL unchanged.');
        }

        // Change + audit row commit together, or neither does.
        DB::transaction(function () use ($miner, $request, $oldUrl, $newUrl) {
            $miner->update(['pool_url' => $newUrl]);

            PoolChangeLog::create([
                'miner_id' => $miner->id,
                'user_id' => $request->user()->id,
                'old_pool_url' => $oldUrl,
                'new_pool_url' => $newUrl,
                // Real client IP only if TrustProxies is configured for your load balancer.
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return redirect()->route('miners.index')->with('status', 'Pool URL updated.');
    }
}
