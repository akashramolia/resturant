<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Public feedback page for one bill. The random token in the link is the access check. */
class FeedbackController extends Controller
{
    public function show(string $token): View
    {
        $fb = $this->find($token);

        return view('feedback.form', ['fb' => $fb, 'r' => $fb->restaurant, 'inv' => $fb->invoice]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $fb = $this->find($token);
        if ($fb->submitted_at === null) {
            $data = $request->validate([
                'overall' => ['required', 'integer', 'between:1,5'],
                'food' => ['nullable', 'integer', 'between:1,5'],
                'service' => ['nullable', 'integer', 'between:1,5'],
                'ambience' => ['nullable', 'integer', 'between:1,5'],
                'comment' => ['nullable', 'string', 'max:1000'],
            ]);
            $fb->update([...$data, 'submitted_at' => now()]);
        }

        return redirect()->route('feedback.show', ['token' => $token]);
    }

    private function find(string $token): Feedback
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{20}$/', $token) === 1, 404);
        $restaurantId = Feedback::query()->withoutGlobalScope('restaurant')->where('token', $token)->value('restaurant_id');
        abort_if($restaurantId === null, 404);
        app(CurrentRestaurant::class)->set((int) $restaurantId);

        return Feedback::query()->with(['restaurant', 'invoice'])->where('token', $token)->firstOrFail();
    }
}
