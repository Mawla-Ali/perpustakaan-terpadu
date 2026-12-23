<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SettingsRequest;
use App\Library\Circulation;
use App\Library\Repository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

final class SettingsController extends Controller
{
    public function __construct(private Repository $repo, private Circulation $circ)
    {
    }

    public function form(): Response
    {
        return $this->page('settings', ['values' => array_map('strval', $this->repo->settings()), 'zones' => SettingsRequest::ZONES]);
    }

    public function save(SettingsRequest $r): RedirectResponse
    {
        $this->circ->updateSettings($r->payload());

        return $this->go('/pengaturan', 'ok', 'Pengaturan disimpan.');
    }
}
