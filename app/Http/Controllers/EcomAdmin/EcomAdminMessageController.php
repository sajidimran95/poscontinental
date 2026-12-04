<?php

namespace App\Http\Controllers\EcomAdmin;

use App\Models\EcomContactMessage;
use Illuminate\Http\Request;

/** Messages sent from the store "Contact us" form (ecom_contact_messages). */
class EcomAdminMessageController extends EcomAdminController
{
    public function index(Request $request)
    {
        $cid = $this->companyId();
        $filter = $request->query('show') === 'all' ? 'all' : 'unread';
        $q = trim((string) $request->query('q', ''));

        $messages = EcomContactMessage::query()
            ->where('company_id', $cid)
            ->when($filter === 'unread', fn ($w) => $w->whereNull('read_at'))
            ->when($q !== '', function ($w) use ($q) {
                $like = $this->like($q);
                $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('message', 'like', $like));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('ecom-admin.messages.index', [
            'messages' => $messages,
            'filter' => $filter,
            'q' => $q,
            'unread' => EcomContactMessage::query()->where('company_id', $cid)->whereNull('read_at')->count(),
            'total' => EcomContactMessage::query()->where('company_id', $cid)->count(),
        ]);
    }

    public function read(Request $request, int $message)
    {
        $m = $this->find($message);
        $m->update(['read_at' => $request->boolean('unread') ? null : now()]);

        return back()->with('status', $request->boolean('unread') ? 'Marked as unread.' : 'Marked as read.');
    }

    public function readAll()
    {
        $n = EcomContactMessage::query()->where('company_id', $this->companyId())->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', $n.' '.str($n === 1 ? 'message' : 'messages').' marked as read.');
    }

    public function destroy(int $message)
    {
        $this->find($message)->delete();

        return back()->with('status', 'Message deleted.');
    }

    private function find(int $id): EcomContactMessage
    {
        return EcomContactMessage::query()->where('company_id', $this->companyId())->findOrFail($id);
    }
}
