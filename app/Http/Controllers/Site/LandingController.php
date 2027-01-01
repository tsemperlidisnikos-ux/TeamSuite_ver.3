<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\ClubHome;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __invoke(): Response|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->route(ClubHome::routeName(auth()->user()));
        }

        return Inertia::render('Public/Landing', $this->promoProps());
    }

    public function onePager(): Response
    {
        return Inertia::render('Public/OnePager', $this->promoProps());
    }

    /**
     * @return array{
     *     screenshots: list<array{src: string, alt: string, title: string, caption: string}>,
     *     videoUrl: string,
     *     onePagerUrl: string
     * }
     */
    private function promoProps(): array
    {
        return [
            'screenshots' => [
                [
                    'src' => '/images/promo/dashboard.png',
                    'alt' => 'Επισκόπηση συλλόγου στο TeamSuite',
                    'title' => 'Επισκόπηση',
                    'caption' => 'Ενεργοί αθλητές, άδειες, αιτήσεις και οικονομική εικόνα σε μία οθόνη.',
                ],
                [
                    'src' => '/images/promo/athletes.png',
                    'alt' => 'Λίστα αθλητών στο TeamSuite',
                    'title' => 'Αθλητές',
                    'caption' => 'Μητρώο αθλητών με φίλτρα, καρτέλα και στοιχεία επικοινωνίας.',
                ],
                [
                    'src' => '/images/promo/attendance.png',
                    'alt' => 'Καταγραφή παρουσιών στο TeamSuite',
                    'title' => 'Παρουσίες',
                    'caption' => 'Παρουσιολόγιο ανά τμήμα και ημερομηνία, με ιστορικό.',
                ],
                [
                    'src' => '/images/promo/parent.png',
                    'alt' => 'Περιοχή γονέα στο TeamSuite',
                    'title' => 'Γονείς',
                    'caption' => 'Πρόγραμμα, οφειλές και ανακοινώσεις για τα παιδιά της οικογένειας.',
                ],
                [
                    'src' => '/images/promo/fees.png',
                    'alt' => 'Συνδρομές και πληρωμές στο TeamSuite',
                    'title' => 'Πληρωμές',
                    'caption' => 'Συνδρομές, οφειλές και εισπράξεις του συλλόγου.',
                ],
            ],
            'videoUrl' => '/promo/teamsuite-promo.mp4',
            'onePagerUrl' => '/promo/teamsuite-one-pager.pdf',
        ];
    }
}
