<?php

namespace App\Livewire\Src\Discover;

use App\Models\Discover;
use App\Models\Service;
use App\Models\Mail;
use Livewire\Component;

class Index extends Component
{
    public $first_name, $last_name, $phone, $email, $message, $website_hp;

    public function save()
    {
        if (!empty($this->website_hp)) {
            $this->reset(['first_name', 'last_name', 'phone', 'email', 'message', 'website_hp']);
            session()->flash('success', 'Pesan berhasil dikirim!');
            return;
        }

        $this->validate([
            'first_name' => 'required|string|max:255',
            'last_name'  => 'required|string|max:255',
            'phone'      => 'required|string|max:20',
            'email'      => 'required|email|max:255',
            'message'    => 'nullable|string|max:5000',
        ]);

        $fullName = trim(implode(' ', array_filter([
            $this->first_name,
            $this->last_name,
        ], static fn ($part) => trim((string) $part) !== '')));

        Mail::create([
            'full_name' => $fullName !== '' ? $fullName : 'Guest',
            'phone'     => $this->phone,
            'email'     => $this->email,
            'message'   => $this->message,
        ]);

        // reset input
        $this->reset(['first_name', 'last_name', 'phone', 'email', 'message', 'website_hp']);

        session()->flash('success', 'Pesan berhasil dikirim!');
    }

    public function render()
    {
        $services = Discover::with([
            'DiscoverLists' => function ($query) {
                $query->where('is_active', true)->orderBy('sort', 'asc');
            }
        ])->orderBy('sort', 'asc')->get();
        return view('livewire.src.discover.index', [
            'services' => $services
        ]);
    }
}
