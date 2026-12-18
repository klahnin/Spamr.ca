<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Rules\FileTypeValidate;
use App\Services\CanadianPhoneNumber;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ContactController extends Controller
{
    public function index()
    {
        $pageTitle  = 'Manage Contacts';
        $contacts   = Contact::belongsToUser()->searchable(['mobile', 'dial_code'])->filter(['status', 'country'])->orderBy('id', 'DESC')->paginate(getPaginate());
        $columns    = Contact::getColumNames();
        // The product accepts Canadian recipients only. Keep the view in sync
        // with the server-side normalizer rather than trusting client input.
        $mobileCode = 'CA';
        $countries  = collect(json_decode(file_get_contents(resource_path('views/partials/country.json'))))
            ->filter(fn ($country) => ($country->country ?? null) === 'Canada')
            ->all();

        return view('Template::user.contact.index', compact('pageTitle', 'contacts', 'columns', 'mobileCode', 'countries'));
    }

    public function save(Request $request, $id = 0)
    {
        $request->validate([
            'country'      => 'nullable|in:Canada',
            'mobile_code'  => 'required|in:1,+1',
            'mobile'       => 'required|regex:/^([0-9\s\-\+\(\)]*)$/',
        ]);

        $mobile = app(CanadianPhoneNumber::class)->normalize($request->mobile_code, $request->mobile);
        if ($mobile === null) {
            return back()->withNotify([['error', 'Enter a valid Canadian 10-digit number with a Canadian area code.']])->withInput();
        }
        $request->merge(['country' => 'Canada', 'mobile_code' => '1', 'mobile' => $mobile]);

        $user = auth()->user();
        if (!$id) {
            if (!$user->hasLimit('available_contact_limit')) {
                $notify[] = ['error', 'You have reached the maximum number of contact limit'];
                return back()->withNotify($notify);
            }
        }

        $contactExists = Contact::belongsToUser()
            ->where('id', '!=', $id)
            ->where('dial_code', $request->mobile_code)
            ->where('mobile', $request->mobile)
            ->exists();

        if ($contactExists) {
            $notify[] = ['error', 'Contact already exists'];
            return back()->withNotify($notify);
        }

        if ($id) {
            $contact = Contact::belongsToUser()->findOrFail($id);
            $message = 'Contact updated successfully';
        } else {
            $message = 'New contact added successfully';
            $contact = new Contact();
        }

        $contact->user_id     = $user->id;
        $contact->firstname   = $request->firstname;
        $contact->lastname    = $request->lastname;
        $contact->email       = $request->email;
        $contact->dial_code   = $request->mobile_code;
        $contact->mobile      = $request->mobile;
        $contact->country     = $request->country;
        $contact->city        = $request->city;
        $contact->state       = $request->state;
        $contact->zip         = $request->zip;
        $contact->save();

        // Editing an existing contact must not consume another plan slot.
        if (!$id) {
            $user->subtractLimitCounter('available_contact_limit');
        }

        $notify[] = ['success', $message];
        return back()->withNotify($notify);
    }

    public function status($id)
    {
        $contact = Contact::belongsToUser()->findOrFail($id);
        $contact->status = $contact->status == \App\Constants\Status::ENABLE
            ? \App\Constants\Status::DISABLE
            : \App\Constants\Status::ENABLE;
        $contact->save();

        return back()->withNotify([['success', 'Contact status changed successfully']]);
    }

    public function importContact(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'max:3072', new FileTypeValidate(['csv', 'xlsx', 'txt'])],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => "Validation Error",
                'errors'  => $validator->errors()->all(),
            ]);
        }

        $columnNames = ['firstname', 'lastname', 'email', 'dial_code', 'mobile', 'country', 'city', 'state', 'zip'];
        $notify      = [];
        try {
            $import = importFileReader($request->file, $columnNames, $columnNames);
            $notify = $import->notifyMessage();
        } catch (Exception $ex) {
            $notify['success'] = false;
            $notify['message'] = $ex->getMessage();
        }
        return response()->json($notify);
    }

    public function exportContact(Request $request)
    {
        $request->validate([
            'columns'     => 'required|array',
            'export_item' => 'required|integer',
            'order_by'    => 'required|in:ASC,DESC',
        ]);

        $contact                = new Contact();
        $contact->exportColumns = $request->columns;
        $contact->fileName      = 'contact.csv';
        $contact->exportItem    = $request->export_item;
        $contact->orderBy       = $request->order_by;

        return $contact->export();
    }

    public function contactSearch()
    {
        $query = Contact::belongsToUser()->active()->searchable(['mobile']);

        if (request()->group_id) {
            $query->whereDoesntHave('groupContact', function ($q) {
                $q->where('group_id', request()->group_id);
            });
        }
        $contacts = $query->paginate(getPaginate());

        return response()->json([
            'success'  => true,
            'contacts' => $contacts,
            'more'     => $contacts->hasMorePages(),
        ]);
    }
}
