@extends('layouts.app')
@section('title', 'Miners')
@section('content')
<div class="page-head">
    <div>
        <h1>My miners</h1>
        <p class="muted" style="margin:0">See your machines and point them at a different pool.</p>
    </div>
    <a href="#add-miner" class="btn btn-primary">+ Add miner</a>
</div>

<div class="stats">
    <div class="stat"><div class="label">Miners</div><div class="value">{{ $miners->count() }}</div></div>
    <div class="stat"><div class="label">Distinct pools</div><div class="value">{{ $miners->pluck('pool_url')->unique()->count() }}</div></div>
    <div class="stat"><div class="label">Pool changes (24 h)</div><div class="value">{{ $changesToday }}</div></div>
</div>

@php($addForm = ! old('miner_id')) {{-- old() values belong to the add form only if it was the one submitted --}}
<div class="grid grid-main">
    <div class="card flush">
        <div class="card-head"><h2>Machines</h2></div>
        @if ($miners->isEmpty())
            <div class="empty">
                <div class="icon">⛏</div>
                <div style="font-weight:600;color:var(--text)">No miners yet</div>
                <div>Add your first machine with the form on this page.</div>
            </div>
        @else
            <table class="table">
                <thead><tr><th>Miner</th><th>Pool</th></tr></thead>
                <tbody>
                @foreach ($miners as $miner)
                    @php($editing = (int) old('miner_id') === $miner->id && $errors->pool->any())
                    <tr id="miner-{{ $miner->id }}">
                        <td style="width:34%">
                            <div class="miner-name">{{ $miner->name }}</div>
                            <div class="muted small mono">{{ $miner->ip_address }}</div>
                            <div class="muted small">Worker: <span class="mono">{{ $miner->worker_name }}</span></div>
                        </td>
                        <td>
                            <div class="pool">
                                @if (str_starts_with(strtolower($miner->pool_url), 'stratum+ssl'))
                                    <span class="badge badge-ssl" title="Encrypted connection">SSL</span>
                                @else
                                    <span class="badge badge-tcp" title="Unencrypted connection">TCP</span>
                                @endif
                                <span class="mono" style="word-break:break-all">{{ preg_replace('#^stratum\+(tcp|ssl)://#i', '', $miner->pool_url) }}</span>
                            </div>
                            <details class="edit" @if($editing) open @endif>
                                <summary class="btn btn-secondary btn-sm" style="margin-top:.5rem">Change pool</summary>
                                <form method="POST" action="{{ route('miners.pool.update', $miner) }}" class="inline-form" novalidate>
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="miner_id" value="{{ $miner->id }}">
                                    <input class="input mono @if($editing) is-invalid @endif" name="pool_url"
                                           value="{{ $editing ? old('pool_url') : $miner->pool_url }}" aria-label="New pool URL" required>
                                    <button class="btn btn-primary btn-sm">Save</button>
                                </form>
                                @if ($editing)<div class="error">{{ $errors->pool->first('pool_url') }}</div>@endif
                                <div class="hint">Format: stratum+tcp://host:port or stratum+ssl://host:port</div>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="grid" style="align-content:start">
        <div class="card" id="add-miner">
            <h2>Add a miner</h2>
            <form method="POST" action="{{ route('miners.store') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" class="input @error('name') is-invalid @enderror" name="name" value="{{ $addForm ? old('name') : '' }}" placeholder="Antminer S19 #1" required>
                    @error('name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="ip_address">IP address</label>
                    <input id="ip_address" class="input mono @error('ip_address') is-invalid @enderror" name="ip_address" value="{{ $addForm ? old('ip_address') : '' }}" placeholder="192.168.1.50" required>
                    @error('ip_address')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="pool_url">Pool URL</label>
                    <input id="pool_url" class="input mono @error('pool_url') is-invalid @enderror" name="pool_url" value="{{ $addForm ? old('pool_url') : '' }}" placeholder="stratum+tcp://pool.example.com:3333" required>
                    <div class="hint">Must start with stratum+tcp:// or stratum+ssl:// and include a port.</div>
                    @error('pool_url')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="worker_name">Worker name</label>
                    <input id="worker_name" class="input mono @error('worker_name') is-invalid @enderror" name="worker_name" value="{{ $addForm ? old('worker_name') : '' }}" placeholder="myaccount.rig1" required>
                    <div class="hint">Letters, numbers, dots, dashes and underscores.</div>
                    @error('worker_name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-primary btn-block">Add miner</button>
            </form>
        </div>

        <div class="card">
            <h2>Recent pool changes</h2>
            @if ($recentChanges->isEmpty())
                <p class="muted small" style="margin:0">No changes yet. Every pool change is recorded here with the time and IP address.</p>
            @else
                <ul class="activity">
                    @foreach ($recentChanges as $log)
                        <li>
                            <div class="what">{{ $log->miner?->name ?? 'Deleted miner' }}</div>
                            <div class="change mono small">
                                <span class="old">{{ $log->old_pool_url }}</span><br>→ {{ $log->new_pool_url }}
                            </div>
                            <div class="muted small" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }} · from {{ $log->ip_address }}</div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
@endsection
