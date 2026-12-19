<?php

namespace App\Services\Audit;

use App\Models\ClubActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Throwable;

class ClubActivityLogger
{
    private static int $silenceDepth = 0;

    public static function silence(): void
    {
        self::$silenceDepth++;
    }

    public static function unsilence(): void
    {
        self::$silenceDepth = max(0, self::$silenceDepth - 1);
    }

    public static function isSilenced(): bool
    {
        return self::$silenceDepth > 0;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutLogging(callable $callback): mixed
    {
        self::silence();
        try {
            return $callback();
        } finally {
            self::unsilence();
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(
        ?string $clubId,
        string $action,
        string $summary,
        string $description,
        ?string $subjectType = null,
        ?string $subjectId = null,
        array $meta = [],
        ?User $actor = null,
    ): void {
        if (self::isSilenced()) {
            return;
        }

        if (! is_string($clubId) || $clubId === '') {
            return;
        }

        try {
            $user = $actor ?? Auth::user();
            $impersonatorId = session('impersonator_id');

            if ($impersonatorId) {
                $meta['impersonator_id'] = $impersonatorId;
                $impersonator = User::query()->find($impersonatorId);
                if ($impersonator) {
                    $meta['impersonator_name'] = $impersonator->name;
                }
            }

            if ($user && ! isset($meta['actor_role'])) {
                $membership = $user->relationLoaded('clubs')
                    ? $user->clubs->firstWhere('id', $clubId)
                    : $user->clubs()->where('clubs.id', $clubId)->first();
                $role = $membership?->pivot?->role;
                if (is_string($role) && $role !== '') {
                    $meta['actor_role'] = $role;
                } elseif ($user->is_platform_admin) {
                    $meta['actor_role'] = 'platform_admin';
                }
            }

            if ($user && ! isset($meta['actor_email']) && is_string($user->email)) {
                $meta['actor_email'] = $user->email;
            }

            $request = request();
            if ($request) {
                $meta['path'] ??= '/'.ltrim($request->path(), '/');
                $meta['method'] ??= $request->method();
                $meta['user_agent'] ??= Str::limit((string) $request->userAgent(), 180);
                $routeName = $request->route()?->getName();
                if (is_string($routeName) && $routeName !== '') {
                    $meta['route'] ??= $routeName;
                }
            }

            $meta['kind'] ??= app(ClubActivityNarrator::class)->kindForAction($action);

            ClubActivityLog::query()->create([
                'club_id' => $clubId,
                'user_id' => $user?->id,
                'action' => Str::limit($action, 64, ''),
                'summary' => Str::limit(trim($summary), 255, ''),
                'description' => trim($description),
                'subject_type' => $subjectType ? Str::limit($subjectType, 64, '') : null,
                'subject_id' => $subjectId !== null ? (string) $subjectId : null,
                'ip_address' => Request::ip(),
                'meta' => $meta === [] ? null : $meta,
                'occurred_at' => now(),
            ]);

            if (app()->bound('request')) {
                request()->attributes->set('club_activity_recorded', true);
            }
        } catch (Throwable $e) {
            report($e);
            Log::warning('Club activity log failed', [
                'club_id' => $clubId,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
