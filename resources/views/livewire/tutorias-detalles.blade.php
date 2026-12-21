<div class="cg-ma-container">
    <div class="cg-ma-header">
        @if(auth()->user()->hasRole('tutor'))
            <h1 class="cg-ma-title" data-translate="material_support_my_tutoring">
                {{ __('material-support.my_tutoring') }}
            </h1>
        @else
            <h1 class="cg-ma-title" data-translate="material_support_tutoring">
                {{ __('material-support.tutoring') }}
            </h1>
        @endif
        @if(auth()->user()->hasRole('student'))
            <p class="cg-ma-subtitle" data-translate="material_support_subtitle">
                {{ __('material-support.subtitle') }}
            </p>
        @endif
    </div>

    @if(auth()->user()->hasRole('tutor') && ($googleCalendarStatus ?? 'ok') !== 'ok')
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; padding: 14px 18px; border-radius: 12px; margin-bottom: 18px;">
            <div style="flex: 1 1 260px; font-size: 0.94rem; line-height: 1.4;">
                @if($googleCalendarStatus === 'needs_reconnect')
                    <strong>Tu conexión con Google Calendar caducó.</strong> Reconéctala para ser el anfitrión de tus próximas tutorías en Meet.
                @else
                    <strong>Conecta tu Google Calendar.</strong> Actívalo para generar salas de Meet propias y entrar como anfitrión a tus clases.
                @endif
            </div>
            <a href="{{ route('tutor.profile.personal-details') }}#google-calendar-section"
               style="display: inline-flex; align-items: center; gap: 6px; background: #d97706; color: #ffffff; font-weight: 600; font-size: 0.9rem; padding: 9px 16px; border-radius: 8px; text-decoration: none; white-space: nowrap;">
                {{ $googleCalendarStatus === 'needs_reconnect' ? 'Reconectar Google Calendar' : 'Conectar Google Calendar' }}
            </a>
        </div>
    @endif

    @if(auth()->user()?->hasRole('tutor'))
        <div x-data="{ feedbackMsg: '' }"
             @direct-request-feedback.window="feedbackMsg = $event.detail.message; setTimeout(() => { feedbackMsg = ''; }, 5000)">
            <template x-if="feedbackMsg">
                <div style="margin-bottom: 14px; padding: 10px 14px; border-radius: 10px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 0.88rem; font-weight: 600;" x-text="feedbackMsg"></div>
            </template>
        </div>
    @endif

    @if(auth()->user()?->hasRole('tutor') && isset($directRequests) && $directRequests->isNotEmpty())
        <div class="cg-direct-requests-card"
             x-data="{
                loadingToken: null,
                counterModalOpen: false,
                counterToken: '',
                counterDate: '',
                counterTime: '',
                counterDuration: '20 min',
                counterNote: '',
                errorMsg: '',
                async respondRequest(url, payload = null, successText = '') {
                    this.errorMsg = '';
                    try {
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: payload ? JSON.stringify(payload) : null
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            this.errorMsg = data.message || 'Ocurrió un error al procesar la solicitud.';
                            return false;
                        }
                        this.counterModalOpen = false;
                        if (successText || data.message) {
                            window.dispatchEvent(new CustomEvent('direct-request-feedback', {
                                detail: { message: successText || data.message }
                            }));
                        }
                        this.$wire.$refresh();
                        return true;
                    } catch (e) {
                        this.errorMsg = 'Error de conexión al procesar la solicitud.';
                        return false;
                    } finally {
                        this.loadingToken = null;
                    }
                },
                openCounter(token, date, time24h, duration) {
                    this.counterToken = token;
                    this.counterDate = date || '';
                    this.counterTime = time24h || '';
                    this.counterDuration = duration || '20 min';
                    this.counterNote = '';
                    this.errorMsg = '';
                    this.counterModalOpen = true;
                }
             }"
             style="margin-bottom: 18px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px;">
                <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0f172a;">Solicitudes de tutoría directa</h4>
                <span style="background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; font-size: 0.78rem; font-weight: 600; padding: 2px 9px; border-radius: 999px;">
                    {{ $directRequests->count() }} {{ $directRequests->count() === 1 ? 'nueva' : 'nuevas' }}
                </span>
            </div>

            <template x-if="errorMsg">
                <div style="margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: #fef2f2; color: #b91c1c; font-size: 0.86rem;" x-text="errorMsg"></div>
            </template>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                @foreach($directRequests as $req)
                    @php
                        $studentName = trim(($req->student_first_name ?? '') . ' ' . ($req->student_last_name ?? '')) ?: 'Estudiante';
                        $initials = collect(explode(' ', $studentName))->filter()->take(2)->map(fn($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                        $formattedDate = $req->current_date ? \Carbon\Carbon::parse($req->current_date)->format('d/m/Y') : '';
                        $isToday = $req->current_date && \Carbon\Carbon::parse($req->current_date)->isToday();
                    @endphp
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 12px 14px; border: 1px solid #f1f5f9; border-radius: 10px; background: #f8fafc;">
                        <div style="display: flex; align-items: center; gap: 12px; min-width: 220px; flex: 1;">
                            <div style="width: 38px; height: 38px; border-radius: 50%; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                {{ $initials ?: 'E' }}
                            </div>
                            <div>
                                <div style="font-weight: 600; color: #0f172a; font-size: 0.94rem;">{{ $studentName }}</div>
                                <div style="font-size: 0.83rem; color: #475569;">
                                    {{ $req->subject_name ?? 'Tutoría' }}
                                    @if($formattedDate)
                                        · {{ $isToday ? 'Hoy, ' : '' }}{{ $formattedDate }}
                                    @endif
                                    @if(!empty($req->display_time))
                                        · {{ $req->display_time }}
                                    @endif
                                    @if(!empty($req->duration_label))
                                        ({{ $req->duration_label }})
                                    @endif
                                </div>
                                @if(!empty($req->note))
                                    <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Nota: {{ $req->note }}</div>
                                @endif
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <button type="button"
                                    :disabled="loadingToken === {{ \Illuminate\Support\Js::from($req->tutor_token) }}"
                                    @click="if (!confirm('¿Seguro que deseas rechazar esta solicitud de tutoría?')) return; loadingToken = {{ \Illuminate\Support\Js::from($req->tutor_token) }}; respondRequest({{ \Illuminate\Support\Js::from(route('tutor-request.reject', $req->tutor_token)) }}, null, 'Solicitud rechazada correctamente.')"
                                    style="padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                                Rechazar
                            </button>
                            <button type="button"
                                    :disabled="loadingToken === {{ \Illuminate\Support\Js::from($req->tutor_token) }}"
                                    @click="openCounter({{ \Illuminate\Support\Js::from($req->tutor_token) }}, {{ \Illuminate\Support\Js::from($req->current_date) }}, {{ \Illuminate\Support\Js::from($req->start_time_24h) }}, {{ \Illuminate\Support\Js::from($req->duration_label) }})"
                                    style="padding: 6px 12px; border-radius: 8px; border: none; background: #f97316; color: #ffffff; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                                Contraofertar
                            </button>
                            <button type="button"
                                    :disabled="loadingToken === {{ \Illuminate\Support\Js::from($req->tutor_token) }}"
                                    @click="loadingToken = {{ \Illuminate\Support\Js::from($req->tutor_token) }}; respondRequest({{ \Illuminate\Support\Js::from(route('tutor-request.accept', $req->tutor_token)) }}, null, 'Solicitud aceptada. Se notificó al estudiante para completar el pago.')"
                                    style="padding: 6px 14px; border-radius: 8px; border: none; background: #219ebc; color: #ffffff; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                                Aceptar
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Modal Contraofertar --}}
            <div x-show="counterModalOpen" x-cloak
                 style="position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.55); display: flex; align-items: center; justify-content: center; padding: 16px;">
                <div @click.away="counterModalOpen = false"
                     style="background: #ffffff; border-radius: 12px; width: 100%; max-width: 420px; padding: 20px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
                    <h4 style="margin: 0 0 12px 0; font-size: 1.05rem; font-weight: 700; color: #0f172a;">Contraofertar horario</h4>
                    <form @submit.prevent="loadingToken = counterToken; respondRequest('{{ url('/solicitud-clase') }}/' + counterToken + '/contraofertar', { counter_date: counterDate, counter_time: counterTime, counter_duration: counterDuration, note: counterNote }, 'Contraoferta enviada al estudiante.')">
                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <div>
                                <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Fecha</label>
                                <input type="date" x-model="counterDate" min="{{ now()->toDateString() }}" required style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Hora de inicio</label>
                                <input type="time" x-model="counterTime" required style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Duración</label>
                                <select x-model="counterDuration" required style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #ffffff;">
                                    @foreach($directRequestDurationOptions ?? ['20 min', '40 min', '1 hora', '1h 20m', '1h 40m', '2 horas'] as $durationOpt)
                                        <option value="{{ $durationOpt }}">{{ $durationOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Nota (opcional)</label>
                                <textarea x-model="counterNote" rows="2" maxlength="300" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px;"></textarea>
                            </div>
                        </div>
                        <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px;">
                            <button type="button" @click="counterModalOpen = false" style="padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-weight: 600; cursor: pointer;">Cancelar</button>
                            <button type="submit" style="padding: 8px 14px; border-radius: 8px; border: none; background: #f97316; color: #fff; font-weight: 600; cursor: pointer;">Enviar contraoferta</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if(auth()->user()?->hasRole('student') && isset($studentDirectRequests) && $studentDirectRequests->isNotEmpty())
        <div class="cg-student-requests-card"
             style="margin-bottom: 18px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px;">
                <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0f172a;">Mis solicitudes enviadas</h4>
                <span style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.78rem; font-weight: 600; padding: 2px 9px; border-radius: 999px;">
                    {{ $studentDirectRequests->count() }}
                </span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                @foreach($studentDirectRequests as $req)
                    @php
                        $tutorName = trim(($req->tutor_first_name ?? '') . ' ' . ($req->tutor_last_name ?? '')) ?: 'Tutor';
                        $initials = collect(explode(' ', $tutorName))->filter()->take(2)->map(fn($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                        $formattedDate = $req->current_date ? \Carbon\Carbon::parse($req->current_date)->format('d/m/Y') : '';
                        $statusMeta = match($req->status) {
                            'accepted' => ['label' => 'Aceptada · Lista para pagar', 'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0'],
                            'countered_by_tutor' => ['label' => 'Contraoferta del tutor', 'bg' => '#fff7ed', 'color' => '#c2410c', 'border' => '#fed7aa'],
                            'countered_by_student' => ['label' => 'Contraoferta enviada', 'bg' => '#eff6ff', 'color' => '#1d4ed8', 'border' => '#bfdbfe'],
                            'paid' => ['label' => 'Pagada y reservada', 'bg' => '#f0fdf4', 'color' => '#166534', 'border' => '#bbf7d0'],
                            'rejected' => ['label' => 'Rechazada', 'bg' => '#fef2f2', 'color' => '#b91c1c', 'border' => '#fecaca'],
                            default => ['label' => 'Pendiente de respuesta', 'bg' => '#f8fafc', 'color' => '#475569', 'border' => '#cbd5e1'],
                        };
                        $detailUrl = route('tutor-request.negotiate', ['token' => $req->student_token]);
                        $payUrl = $detailUrl . '?open_payment=1';
                    @endphp
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 12px 14px; border: 1px solid #f1f5f9; border-radius: 10px; background: #f8fafc;">
                        <div style="display: flex; align-items: center; gap: 12px; min-width: 220px; flex: 1;">
                            <div style="width: 38px; height: 38px; border-radius: 50%; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                {{ $initials ?: 'T' }}
                            </div>
                            <div>
                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
                                    <span style="font-weight: 600; color: #0f172a; font-size: 0.94rem;">{{ $tutorName }}</span>
                                    <span style="background: {{ $statusMeta['bg'] }}; color: {{ $statusMeta['color'] }}; border: 1px solid {{ $statusMeta['border'] }}; font-size: 0.74rem; font-weight: 600; padding: 2px 8px; border-radius: 999px;">
                                        {{ $statusMeta['label'] }}
                                    </span>
                                </div>
                                <div style="font-size: 0.83rem; color: #475569; margin-top: 2px;">
                                    {{ $req->subject_name ?? 'Tutoría' }}
                                    @if($formattedDate) · {{ $formattedDate }} @endif
                                    @if(!empty($req->display_time)) · {{ $req->display_time }} @endif
                                    @if(!empty($req->duration_label)) ({{ $req->duration_label }}) @endif
                                    @if(($req->estimated_price ?? 0) > 0) · <strong>Bs. {{ number_format((float) $req->estimated_price, 2) }}</strong> @endif
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            @if(!empty($req->can_pay))
                                <a href="{{ $payUrl }}"
                                   style="padding: 7px 14px; border-radius: 8px; background: #219ebc; color: #ffffff; font-size: 0.84rem; font-weight: 600; text-decoration: none;">
                                    Pagar ahora
                                </a>
                            @endif
                            <a href="{{ $detailUrl }}"
                               style="padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.84rem; font-weight: 600; text-decoration: none;">
                                Ver detalle
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="cg-ma-layout">

        <aside class="cg-ma-sidebar">
            <div class="cg-ma-sidebar-header">
            </div>

            <div class="cg-ma-booking-list">
                {{-- {{ dd($slotBookings) }} --}}
                @forelse($slotBookings as $booking)
                    {{-- {{ dd($booking->attachments->count()) }} --}}
                    <div wire:click="selectBooking({{ $booking->id }})"
                        class="cg-ma-booking-item {{ $selectedBookingId == $booking->id ? 'is-active' : '' }}">
                        <div
                            style="position: relative; margin-bottom: 4px; display: flex; align-items: center; min-height: 20px;">
                            <span
                                class="cg-ma-date"
                                data-material-date="{{ \Carbon\Carbon::parse($booking->start_time)->toDateString() }}"
                                data-format="short">
                                {{ \Carbon\Carbon::parse($booking->start_time)->translatedFormat('d M Y') }}
                            </span>

                            {{-- PUNTO VERDE Y TEXTO DINÁMICO --}}
                            @if ($firstBooking == $booking->id)
                                <div class="cg-ma-next-badge">
                                    <span class="cg-ma-dot"></span>
                                    <p data-translate="material_support_next_tutoring">
                                        {{ __('material-support.next_tutoring') }}
                                    </p>
                                </div>
                            @endif
                        </div>
                        @php
                            $files = $booking?->attachments;
                            $quantityFiles = $files->count();
                            // dd($quantityFiles);
                            //OBtener datos del usuario correspondiente
                            $tutor = $this->UserData($booking->tutor_id);
                            $student = $this->UserData($booking->student_id);
                        @endphp

                        <span class="cg-ma-subject subject-translatable" 
                              data-subject-id="{{ $booking->subject_id ?? '' }}" 
                              data-subject-fallback="{{ $booking->subject->name ?? ($booking->description ?? __('material-support.session', ['id' => $booking->id])) }}">
                            {{ $booking->subject->name ?? ($booking->description ?? __('material-support.session', ['id' => $booking->id])) }}
                        </span>
                        <h4 class="cg-ma-tutor">
                            {{ auth()->user()->hasRole('student')
                                ? __('material-support.tutor', ['name' => trim($tutor->first_name . ' ' . $tutor->last_name)])
                                : __('material-support.student', ['name' => trim($student->first_name . ' ' . $student->last_name)])
                            }}
                        </h4>
                        <p class="cg-ma-info">
                            <span data-translate="material_support_schedule">
                                {{ __('material-support.schedule') }}
                            </span>
                            {{ \Carbon\Carbon::parse($booking->start_time)->format('H:i') }} -
                            {{ \Carbon\Carbon::parse($booking->end_time)->format('H:i') }}
                            •
                            @if($quantityFiles)
                                {{ __('material-support.files_count', ['count' => $quantityFiles]) }}
                            @else
                                <span data-translate="material_support_no_material">
                                    {{ __('material-support.no_material') }}
                                </span>
                            @endif
                        </p>
                    </div>
                @empty
                    <div class="cg-ma-empty">{{ __('material-support.no_future_tutoring') }}</div>
                @endforelse
            </div>
        </aside>
        <main class="cg-ma-workspace">
            @if ($selectedBooking)

                @php
                    $files = $selectedBooking?->attachments;
                    $quantityFiles = $files->count();

                    $statusValue = trim((string) $selectedBooking->status);
$statusKey = mb_strtolower($statusValue);

                    $bookingStatuses = [
                        '1' => [
                            'text' => __('material-support.accepted'),
                            'translate' => 'material_support_status_accepted',
                        ],
                        'accepted' => [
                            'text' => __('material-support.accepted'),
                            'translate' => 'material_support_status_accepted',
                        ],
                        'aceptado' => [
                            'text' => __('material-support.accepted'),
                            'translate' => 'material_support_status_accepted',
                        ],
                        'aceito' => [
                            'text' => __('material-support.accepted'),
                            'translate' => 'material_support_status_accepted',
                        ],

                        '2' => [
                            'text' => __('material-support.pending'),
                            'translate' => 'material_support_status_pending',
                        ],
                        'pending' => [
                            'text' => __('material-support.pending'),
                            'translate' => 'material_support_status_pending',
                        ],
                        'pendiente' => [
                            'text' => __('material-support.pending'),
                            'translate' => 'material_support_status_pending',
                        ],
                        'pendente' => [
                            'text' => __('material-support.pending'),
                            'translate' => 'material_support_status_pending',
                        ],

                        '3' => [
                            'text' => __('material-support.not_completed'),
                            'translate' => 'material_support_status_not_completed',
                        ],
                        'not_completed' => [
                            'text' => __('material-support.not_completed'),
                            'translate' => 'material_support_status_not_completed',
                        ],
                        'not completed' => [
                            'text' => __('material-support.not_completed'),
                            'translate' => 'material_support_status_not_completed',
                        ],
                        'no completado' => [
                            'text' => __('material-support.not_completed'),
                            'translate' => 'material_support_status_not_completed',
                        ],
                        'não concluído' => [
                            'text' => __('material-support.not_completed'),
                            'translate' => 'material_support_status_not_completed',
                        ],

                        '4' => [
                            'text' => __('material-support.observed'),
                            'translate' => 'material_support_status_observed',
                        ],
                        'observed' => [
                            'text' => __('material-support.observed'),
                            'translate' => 'material_support_status_observed',
                        ],
                        'observado' => [
                            'text' => __('material-support.observed'),
                            'translate' => 'material_support_status_observed',
                        ],

                        '5' => [
                            'text' => __('material-support.completed'),
                            'translate' => 'material_support_status_completed',
                        ],
                        'completed' => [
                            'text' => __('material-support.completed'),
                            'translate' => 'material_support_status_completed',
                        ],
                        'completado' => [
                            'text' => __('material-support.completed'),
                            'translate' => 'material_support_status_completed',
                        ],
                        'concluído' => [
                            'text' => __('material-support.completed'),
                            'translate' => 'material_support_status_completed',
                        ],
                    ];

                    $currentBookingStatus = $bookingStatuses[$statusKey] ?? [
                        'text' => ucfirst($statusValue),
                        'translate' => null,
                    ];
                @endphp
                <div class="cg-ma-workspace-content">
                    <div class="cg-ma-detail-header">
                        <span class="cg-ma-badge subject-translatable" 
                              data-subject-id="{{ $selectedBooking->subject_id ?? '' }}" 
                              data-subject-fallback="{{ $selectedBooking->subject->name ?? __('material-support.subject_id', ['id' => $selectedBooking->subject_id]) }}">
                            {{ $selectedBooking->subject->name ?? __('material-support.subject_id', ['id' => $selectedBooking->subject_id]) }}
                        </span>
                        <p class="cg-ma-detail-meta">
                            <span data-translate="material_support_day">
                                {{ __('material-support.day') }}
                            </span>

                            <span
                                data-material-date="{{ \Carbon\Carbon::parse($selectedBooking->start_time)->toDateString() }}"
                                data-format="full">
                                {{ \Carbon\Carbon::parse($selectedBooking->start_time)->translatedFormat('l, d \d\e F, Y') }}
                            </span>

                            |

                            <span data-translate="material_support_time">
                                {{ __('material-support.time') }}
                            </span>

                            {{ \Carbon\Carbon::parse($selectedBooking->start_time)->format('H:i') }} a
                            {{ \Carbon\Carbon::parse($selectedBooking->end_time)->format('H:i') }} hrs
                        </p>
                        <p
                            style="color: #666; font-weight: 500; font-size: 0.9rem; margin-top: 10px; margin-bottom: 5px;">
                            <span data-translate="material_support_status">
                                {{ __('material-support.status') }}
                            </span>
                            <span
                                style="margin-left: 4px; color: #0284c7; font-weight: 600"
                                @if($currentBookingStatus['translate']) data-translate="{{ $currentBookingStatus['translate'] }}" @endif>
                                {{ $currentBookingStatus['text'] }}
                            </span>
                        </p>
                    </div>

                    @if (auth()->user()->hasRole('student'))
                        <!-- SECCIÓN DE BOTONES DE ACCIÓN (Reemplaza la dropzone gigante) -->
                        <div class="cg-ma-actions-bar"
                            style="margin-bottom: 25px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">

                            <!-- Botón disparador principal -->
                            <button type="button" wire:click="$set('mostrarBotonSubida', true)"
                                class="cg-ma-btn-trigger"
                                style="background-color: #0f172a; color: white; padding: 10px 18px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                                ➕ <span data-translate="material_support_add_material">
                                        {{ __('material-support.add_material') }}
                                    </span>
                            </button>

                            <!-- TAG GENERADO DINÁMICAMENTE (Solo aparece al pulsar el anterior) -->
                            @if ($mostrarBotonSubida)
                                <button type="button"
                                    wire:click="$dispatch('openModalMaterialApoyo', { modalUpdat: true})"
                                    class="cg-ma-btn-dynamic-upload"
                                    style="background-color: #10b981; color: white; padding: 10px 18px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; animation: fadeIn 0.3s ease-in-out;">
                                    📎 <span data-translate="material_support_attach_file">
                                            {{ __('material-support.attach_file') }}
                                        </span>
                                </button>
                            @endif

                        </div>

                        <livewire:modal-material-apoyo />
                    @endif

                    <div class="cg-ma-files-section">
                        <h3 class="cg-ma-section-title" data-translate="material_support_attached_file_title">
                            {{ __('material-support.attached_file_title') }}
                        </h3>
                        @forelse ($files as $file)
                            <!-- CONTENEDOR UNIFICADO (Agrupa archivo + contexto con el mismo fondo) -->
                            <div class="cg-ma-unified-card-wrapper"
                                style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 16px;">

                                <!-- Bloque del Archivo -->
                                <div class="cg-ma-files-grid" style="margin-bottom: 12px;">
                                    <div class="cg-ma-file-card" style="margin-bottom: 0;">
                                        <div class="cg-ma-file-info">
                                            <span class="cg-ma-file-icon">
                                                {{ in_array($file->extension, ['pdf', 'doc', 'docx']) ? '📄' : '🖼️' }}
                                            </span>
                                            <div class="cg-ma-file-details">
                                                <p class="cg-ma-file-name" title="{{ $file->original_name }}">
                                                    {{ $file->original_name }}</p>
                                                <p class="cg-ma-file-size" data-translate="material_support_saved">
                                                    {{ __('material-support.saved') }}
                                                </p>
                                            </div>
                                        </div>
                                        <div class="cg-ma-file-actions">
                                            <button wire:click="downloadMaterial({{ $file->id }})" class="cg-ma-btn-view">
                                                <span data-translate="material_support_download">
                                                    {{ __('material-support.download') }}
                                                </span>
                                            </button>
                                            @if (auth()->user()->hasRole('student'))
                                                <!-- Botón Eliminar con SVG -->
                                                <button wire:click="deleteMaterial({{ $file->id }})"
                                                    wire:confirm="{{ __('material-support.delete_confirm') }}"
                                                    class="cg-ma-btn-delete"
                                                    style="display: inline-flex; align-items: center; justify-content: center; padding: 6px; width: 36px; height: 36px;"
                                                    title="{{ __('material-support.delete') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                        viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"
                                                        style="width: 18px; height: 18px;">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                    </svg>
                                                </button>

                                                <!-- Botón Editar con SVG -->
                                                <button
                                                    wire:click="$dispatch('openModalMaterialApoyo', { modalUpdat: true, idfile: {{ $file->id }} })"
                                                    class="cg-ma-btn-delete"
                                                    style="background-color: #f59e0b; display: inline-flex; align-items: center; justify-content: center; padding: 6px; width: 36px; height: 36px;"
                                                    title="{{ __('material-support.edit') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                        viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"
                                                        style="width: 18px; height: 18px; color: white;">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                    </svg>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Bloque del Contexto (Dentro del contenedor, integrado estéticamente) -->
                                <div class="cg-ma-description-box"
                                    style="margin-bottom: 0; height: auto; min-height: auto; max-height: 110px; overflow-y: auto; background-color: transparent; border: none; padding: 2px 6px;">
                                    {!! $file->description
                                        ? '<strong style="display:block; margin-bottom: 6px; color: #334155;">' . __('material-support.context') . '</strong>' . $file->description
                                        : '<em>' . __('material-support.no_description') . '</em>' !!}
                                </div>

                            </div>
                        @empty
                            <p class="cg-ma-empty" data-translate="material_support_no_attached_material">
                                {{ __('material-support.no_attached_material') }}
                            </p>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="cg-ma-no-selection">
                    <p data-translate="material_support_select_tutoring">
                        {{ __('material-support.select_tutoring') }}
                    </p>
                </div>
            @endif
        </main>
    </div>

    <script>
        function getMaterialSupportLocale(lang) {
            const locales = {
                es: 'es-ES',
                en: 'en-US',
                pt: 'pt-BR',
            };

            return locales[lang] || 'es-ES';
        }

        function formatMaterialSupportDate(dateValue, formatType, lang) {
            const date = new Date(dateValue + 'T00:00:00');
            const locale = getMaterialSupportLocale(lang);

            if (formatType === 'full') {
                return new Intl.DateTimeFormat(locale, {
                    weekday: 'long',
                    day: '2-digit',
                    month: 'long',
                    year: 'numeric',
                }).format(date);
            }

            return new Intl.DateTimeFormat(locale, {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
            }).format(date);
        }

        function applyMaterialSupportDateTranslations() {
            const lang = typeof getCurrentLanguage === 'function'
                ? getCurrentLanguage()
                : (localStorage.getItem('selectedLanguage') || 'es');

            document.querySelectorAll('[data-material-date]').forEach(function (element) {
                const dateValue = element.getAttribute('data-material-date');
                const formatType = element.getAttribute('data-format') || 'short';

                if (!dateValue) {
                    return;
                }

                element.textContent = formatMaterialSupportDate(dateValue, formatType, lang);
            });
        }

        function applyMaterialSupportTextTranslations() {
            const lang = typeof getCurrentLanguage === 'function'
                ? getCurrentLanguage()
                : (localStorage.getItem('selectedLanguage') || 'es');

            const currentTranslations = typeof translations !== 'undefined'
                ? (translations[lang] || translations.es)
                : null;

            if (!currentTranslations) {
                return;
            }

            document.querySelectorAll('.cg-ma-container [data-translate]').forEach(function (element) {
                const key = element.getAttribute('data-translate');

                if (currentTranslations[key]) {
                    element.innerHTML = currentTranslations[key];
                }
            });
        }

        function applyMaterialSupportTranslations() {
            applyMaterialSupportTextTranslations();
            applyMaterialSupportDateTranslations();
        }

        function applyMaterialSupportTranslationsDelayed() {
            applyMaterialSupportTranslations();

            setTimeout(applyMaterialSupportTranslations, 100);
            setTimeout(applyMaterialSupportTranslations, 300);
        }

        document.addEventListener('DOMContentLoaded', applyMaterialSupportTranslationsDelayed);
        document.addEventListener('languageChanged', applyMaterialSupportTranslationsDelayed);
        document.addEventListener('livewire:navigated', applyMaterialSupportTranslationsDelayed);
        document.addEventListener('livewire:morph.updated', applyMaterialSupportTranslationsDelayed);
        document.addEventListener('livewire:update', applyMaterialSupportTranslationsDelayed);

        document.addEventListener('livewire:init', function () {
            if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
                return;
            }

            Livewire.hook('morph.updated', function () {
                applyMaterialSupportTranslationsDelayed();
            });

            Livewire.hook('morph.added', function () {
                applyMaterialSupportTranslationsDelayed();
            });
        });

        applyMaterialSupportTranslationsDelayed();
    </script>

    <style>
        /* ==========================================================================
   Contenedor Principal y Adaptabilidad (Viewport Fit)
   ========================================================================== */
        .cg-ma-container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: #333333;
            box-sizing: border-box;
            height: calc(100vh - 100px);
            min-height: 500px;
            display: flex;
            flex-direction: column;
        }

        .cg-ma-container *,
        .cg-ma-container *::before,
        .cg-ma-container *::after {
            box-sizing: inherit;
        }

        .cg-ma-header {
            flex-shrink: 0;
            margin-bottom: 20px;
        }

        .cg-ma-title {
            font-size: 1.6rem;
            font-weight: 700;
            color: #1a1a1a;
            margin: 0 0 6px 0;
        }

        .cg-ma-subtitle {
            font-size: 0.9rem;
            color: #666666;
            margin: 0;
        }

        /* ==========================================================================
   Estructura Layout (Responsivo)
   ========================================================================== */
        .cg-ma-layout {
            display: flex;
            flex-direction: column;
            gap: 20px;
            flex-grow: 1;
            overflow: hidden;
            min-height: 0;
        }

        @media (min-width: 992px) {
            .cg-ma-layout {
                display: grid;
                grid-template-columns: 360px 1fr;
                height: 100%;
            }
        }

        /* ==========================================================================
   Columna Izquierda: Barra Lateral
   ========================================================================== */
        .cg-ma-sidebar {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            display: flex;
            flex-direction: column;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            overflow: hidden;
            max-height: 40vh;
        }

        @media (min-width: 992px) {
            .cg-ma-sidebar {
                max-height: 100%;
            }
        }

        .cg-ma-sidebar-header {
            padding: 14px 18px;
            background-color: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            flex-shrink: 0;
        }

        .cg-ma-booking-list {
            flex-grow: 1;
            overflow-y: auto;
            height: 100%;
        }

        /* ==========================================================================
   Elemento de Tutoría y Punto Verde
   ========================================================================== */
        .cg-ma-booking-item {
            padding: 16px 18px;
            border-bottom: 1px solid #f1f5f9;
            border-left: 4px solid transparent;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .cg-ma-booking-item:hover {
            background-color: #f8fafc;
        }

        .cg-ma-booking-item.is-active {
            background-color: #f0f9ff;
            border-left-color: #0284c7;
        }

        .cg-ma-date {
            font-size: 0.75rem;
            font-weight: 800;
            color: #75868f;
        }

        .cg-ma-next-badge {
            position: absolute;
            right: 0;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .cg-ma-next-badge p {
            font-size: 0.75rem;
            font-weight: 700;
            color: #22ad2f;
            margin: 0;
        }

        .cg-ma-dot {
            width: 8px;
            height: 8px;
            background-color: #22ad2f;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 2px rgba(34, 173, 47, 0.2);
        }

        .cg-ma-subject {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 4px;
        }

        .cg-ma-booking-item.is-active .cg-ma-subject {
            color: #0284c7;
        }

        .cg-ma-tutor {
            margin: 0 0 4px 0;
            font-size: 0.95rem;
            font-weight: 600;
            color: #1e293b;
        }

        .cg-ma-info {
            margin: 0;
            font-size: 0.8rem;
            font-weight: 700;
            color: #8c96a3;
        }

        /* ==========================================================================
   Columna Derecha: Área de Trabajo
   ========================================================================== */
        .cg-ma-workspace {
            background: #ffffff;
            border: 1px solid #8aaef7;
            border-radius: 12px;
            display: flex;
            flex-direction: column;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            flex-grow: 1;
            overflow-y: auto;
            height: auto;
            min-height: 0;
        }

        @media (min-width: 992px) {
            .cg-ma-workspace {
                height: 100%;
            }
        }

        .cg-ma-workspace-content {
            padding: 24px;
            display: flex;
            flex-direction: column;
        }

        .cg-ma-no-selection {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: #64748b;
            font-size: 0.95rem;
            padding: 40px 20px;
        }

        /* Detalles del área de trabajo */
        .cg-ma-detail-header {
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 16px;
            margin-bottom: 20px;
            flex-shrink: 0;
        }

        .cg-ma-badge {
            display: inline-block;
            padding: 4px 10px;
            background-color: #e0f2fe;
            color: #0369a1;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-bottom: 8px;
        }

        /* Componente Dropzone */
        .cg-ma-upload-box {
            margin-bottom: 24px;
            flex-shrink: 0;
        }

        .cg-ma-dropzone {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 28px 20px;
            border: 2px dashed #cbd5e1;
            border-radius: 10px;
            background-color: #f8fafc;
            cursor: pointer;
            transition: all 0.2s ease;
            text-align: center;
        }

        .cg-ma-dropzone:hover {
            border-color: #0284c7;
            background-color: #f0f9ff;
        }

        .cg-ma-dropzone-icon {
            font-size: 2rem;
            margin-bottom: 8px;
        }

        .cg-ma-dropzone-text {
            font-size: 0.9rem;
            font-weight: 600;
            color: #334155;
        }

        .cg-ma-dropzone-hint {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-top: 4px;
        }

        .cg-ma-file-input {
            display: none;
        }

        /* Grilla de Archivos */
        .cg-ma-files-section {
            flex-shrink: 0;
        }

        .cg-ma-section-title {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #94a3b8;
            margin: 0 0 12px 0;
        }

        .cg-ma-files-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }

        @media (min-width: 768px) {
            .cg-ma-files-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
        }

        .cg-ma-file-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 14px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .cg-ma-file-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }

        .cg-ma-file-icon {
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .cg-ma-file-details {
            min-width: 0;
        }

        .cg-ma-file-name {
            margin: 0 0 2px 0;
            font-size: 0.85rem;
            font-weight: 600;
            color: #334155;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .cg-ma-file-size {
            margin: 0;
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .cg-ma-file-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }

        .cg-ma-btn-view {
            padding: 6px 12px;
            font-size: 0.75rem;
            font-weight: 600;
            color: #475569;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            cursor: pointer;
        }

        .cg-ma-btn-delete {
            padding: 6px;
            font-size: 0.95rem;
            background: transparent;
            border: none;
            cursor: pointer;
            opacity: 0.7;
        }

        .cg-ma-btn-delete:hover {
            opacity: 1;
        }


        /* ==========================================================================
   CAJA DE CONTEXTO / DESCRIPCIÓN (Romper palabras y scroll)
   ========================================================================== */
        .cg-ma-description-box {
            margin-top: 24px;
            padding: 8px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.95rem;
            color: #475569;
            /* line-height: 1.3; */

            /* 1. Obligar a romper palabras gigantes (pepedpeeeee...) */
            overflow-wrap: break-word;
            word-wrap: break-word;
            word-break: break-word;

            /* 2. Respetar los saltos de línea (párrafos) que escriba el usuario */
            /* white-space: pre-wrap;  */

            /* 3. Evitar que crezca infinitamente (Scroll interno) */
            max-height: 70px;
            overflow-y: auto;

            width: 100%;
            box-sizing: border-box;
        }


        /* Scrollbars Personalizados para todos los contenedores */
        .cg-ma-booking-list::-webkit-scrollbar,
        .cg-ma-workspace::-webkit-scrollbar,
        .cg-ma-description-box::-webkit-scrollbar {
            width: 6px;
        }

        .cg-ma-booking-list::-webkit-scrollbar-track,
        .cg-ma-workspace::-webkit-scrollbar-track,
        .cg-ma-description-box::-webkit-scrollbar-track {
            background: transparent;
        }

        .cg-ma-booking-list::-webkit-scrollbar-thumb,
        .cg-ma-workspace::-webkit-scrollbar-thumb,
        .cg-ma-description-box::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 10px;
        }
    </style>
</div>
