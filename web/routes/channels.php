<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('field-tracks', fn (User $user) => $user->role === 'central-admin' && $user->hasVerifiedEmail());
