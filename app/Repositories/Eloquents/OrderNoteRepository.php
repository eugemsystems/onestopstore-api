<?php

namespace App\Repositories\Eloquents;

use Exception;
use App\Models\OrderNote;
use App\Helpers\Helpers;
use App\GraphQL\Exceptions\ExceptionHandler;
use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Models\Order;
use App\Support\AccessGuard;

class OrderNoteRepository extends BaseRepository
{
    public function boot()
    {
        try {
            $this->pushCriteria(app(RequestCriteria::class));
        } catch (ExceptionHandler $e) {
            throw new ExceptionHandler($e->getMessage(), $e->getCode());
        }
    }

    function model()
    {
        return OrderNote::class;
    }

    public function index($request)
    {
        $q = $this->notesForUser();
        if ($request->order_id) {
            $q->where('order_id', $request->order_id);
        }
        if ($request->privacy) {
            $q->where('privacy', $request->privacy);
        }
        return $q->latest('created_at')->paginate($request->paginate ?? $q->count());
    }

    public function store($request)
    {
        $user = request()->user();
        $staff = AccessGuard::isStaff($user);
        if (!$staff) {
            abort_unless(Order::whereKey($request->order_id)->where('consumer_id', $user?->id)->exists(), 403);
        }

        return $this->model->create([
            'order_id' => $request->order_id,
            'note' => $request->note,
            'privacy' => $staff ? $request->privacy : 'public',
            'created_by_id' => Helpers::getCurrentUserId(),
        ]);
    }

    public function show($id)
    {
        return $this->notesForUser()->findOrFail($id);
    }

    /** Staff see every note. Anyone else only sees notes on their own orders. */
    private function notesForUser()
    {
        $user = request()->user();
        $q = $this->model->newQuery();
        if (!AccessGuard::isStaff($user)) {
            $q->whereHas('order', fn ($order) => $order->where('consumer_id', $user?->id));
        }

        return $q;
    }

    public function update($request, $id)
    {
        $note = $this->model->findOrFail($id);
        $note->update($request);
        return $note->fresh();
    }

    public function destroy($id)
    {
        return $this->model->destroy($id);
    }
}
