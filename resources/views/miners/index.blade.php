@extends('layouts.app')
@section('title', 'Miners')
@section('content')
<h1>My miners</h1>

<table>
    <thead><tr><th>Name</th><th>IP</th><th>Worker</th><th>Pool URL</th></tr></thead>
    <tbody>
    @forelse ($miners as $miner)
        <tr>
            <td>{{ $miner->name }}</td>
            <td>{{ $miner->ip_address }}</td>
            <td>{{ $miner->worker_name }}</td>
            <td>
                <form method="POST" action="{{ route('miners.pool.update', $miner) }}">
                    @csrf @method('PATCH')
                    <input name="pool_url" value="{{ $miner->pool_url }}" size="40" required>
                    <button>Save</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="4">No miners yet.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Add a miner</h2>
<form method="POST" action="{{ route('miners.store') }}">
    @csrf
    <label>Name <input name="name" value="{{ old('name') }}" required></label>
    <label>IP address <input name="ip_address" value="{{ old('ip_address') }}" required></label>
    <label>Pool URL <input name="pool_url" value="{{ old('pool_url') }}" placeholder="stratum+tcp://pool.example.com:3333" size="40" required></label>
    <label>Worker name <input name="worker_name" value="{{ old('worker_name') }}" required></label>
    <p><button>Add miner</button></p>
</form>
@endsection
