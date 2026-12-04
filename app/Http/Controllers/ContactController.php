<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function show(Request $request, Contact $contact): View
    {
        abort_unless($contact->user_id === $request->user()?->id, 404);

        return view('contacts.show', [
            'contact' => $contact,
            'loanBalance' => $contact->ledgerBalance('loan'),
            'debtBalance' => $contact->ledgerBalance('debt'),
        ]);
    }

    public function loans(Request $request, Contact $contact): View
    {
        abort_unless($contact->user_id === $request->user()?->id, 404);

        return view('contacts.history', ['contact' => $contact, 'ledgerType' => 'loan']);
    }

    public function debts(Request $request, Contact $contact): View
    {
        abort_unless($contact->user_id === $request->user()?->id, 404);

        return view('contacts.history', ['contact' => $contact, 'ledgerType' => 'debt']);
    }
}
