<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\Core\View\View;
use App\Model\Schedule;
use App\Service\AuthService;
use App\Service\ClinicDirectoryService;
use App\Service\ScheduleService;
use DomainException;

/**
 * "Takvimim": doktor kendi çalışma satırlarını ve randevu süresini yönetir (FR18). İzinleri yalnızca görür.
 * Doktor kimliği formdan değil her zaman oturumdan alınır.
 */
final class DoctorScheduleController extends AbstractController
{
    private const PAGE = '/doctor/schedule';

    public function __construct(
        View $view,
        Session $session,
        AuthService $auth,
        private readonly ScheduleService $schedules,
        private readonly ClinicDirectoryService $directory,
    ) {
        parent::__construct($view, $session, $auth);
    }

    public function show(Request $request): Response
    {
        try {
            $doctor = $this->directory->doctor($this->user()->id());
        } catch (DomainException) {
            // Süper yönetici her rotaya girebilir ama kendi takvimi yoktur; doktor seçme ekranına gider
            return $this->redirect('/secretary/doctors');
        }

        return $this->render('doctor/schedule', [
            'title' => 'Takvimim',
            'doctor' => $doctor,
            'rows' => $this->schedules->schedules($doctor->id()),
            'timeOffs' => $this->schedules->upcomingTimeOffs($doctor->id()),
            'dayNames' => Schedule::DAY_NAMES,
        ]);
    }

    public function addRow(Request $request): Response
    {
        try {
            $row = $this->schedules->addRow(
                $this->user()->id(),
                self::requireInt($request->input('day_of_week'), 'day_of_week'),
                (string) $request->input('start_time'),
                (string) $request->input('end_time'),
                $this->user(),
            );
        } catch (DomainException $e) {
            return $this->failed($request, $e, self::PAGE);
        }

        $this->success(sprintf('%s %s-%s çalışma satırı eklendi.', $row->dayName(), $row->startTime, $row->endTime));

        return $this->redirect(self::PAGE);
    }

    public function deleteRow(Request $request): Response
    {
        try {
            $this->schedules->deleteRow(self::requireInt($request->param('id'), 'id'), $this->user());
        } catch (DomainException $e) {
            return $this->failed($request, $e, self::PAGE);
        }

        $this->success('Çalışma satırı silindi. Mevcut randevular etkilenmez.');

        return $this->redirect(self::PAGE);
    }

    public function changeSlotMinutes(Request $request): Response
    {
        try {
            $doctor = $this->schedules->changeSlotMinutes(
                $this->user()->id(),
                (int) self::toInt($request->input('slot_minutes')),
                $this->user(),
            );
        } catch (DomainException $e) {
            return $this->failed($request, $e, self::PAGE);
        }

        $this->success(sprintf('Randevu süresi %d dakika yapıldı. Alınmış randevular değişmez.', $doctor->slotMinutes));

        return $this->redirect(self::PAGE);
    }
}
