@php
    $card = $idCardData;

    $frontWaveSvg = '<svg class="mod-card-wave" viewBox="0 0 340 214" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        .'<path d="M0,51 L340,51 L340,128 C265,106 205,114 135,136 C82,152 38,160 0,150 Z" fill="#cbe8e0"/>'
        .'<circle cx="96" cy="84" r="3.8" fill="#84ccb9"/>'
        .'<circle cx="101" cy="96" r="2.3" fill="#9fd7c7"/>'
        .'<circle cx="92" cy="108" r="3.2" fill="#84ccb9"/>'
        .'<circle cx="12" cy="102" r="2.8" fill="#9fd7c7"/>'
        .'<circle cx="20" cy="116" r="4.2" fill="#84ccb9"/>'
        .'<circle cx="10" cy="130" r="2.4" fill="#9fd7c7"/>'
        .'</svg>';

    $backWaveSvg = '<svg class="mod-card-wave" viewBox="0 0 340 214" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        .'<path d="M0,0 L340,0 L340,26 C260,44 185,18 105,34 C58,43 24,38 0,28 Z" fill="#cbe8e0"/>'
        .'<path d="M0,192 C70,174 145,204 225,186 C275,175 312,178 340,188 L340,214 L0,214 Z" fill="#cbe8e0"/>'
        .'</svg>';

    $isFemale = ! empty($card['is_female']);
    $basePath = rtrim((string) request()->getBasePath(), '/');
    $femaleAvatarUrl = $basePath.'/images/avatar-female.png';
    $avatarFallbackHtml = $isFemale
        ? '<img src="'.e($femaleAvatarUrl).'" alt="أيقونة أنثى" class="mod-photo-fallback-img" data-avatar-gender="female">'
        : '<svg viewBox="0 0 64 72" xmlns="http://www.w3.org/2000/svg" data-avatar-gender="male" role="img" aria-label="أيقونة رجل">'
            .'<circle cx="32" cy="23" r="13" fill="#64748b"/>'
            .'<path d="M11 68c1.4-14.2 9.4-23.5 21-23.5S51.6 53.8 53 68H11z" fill="#64748b"/>'
            .'<path d="M26 44.5l6 8.5 6-8.5h-12z" fill="#f8fbfa"/>'
            .'<path d="M30.5 47.5h3l1 12.5-2.5 3.5-2.5-3.5 1-12.5z" fill="#94a3b8"/>'
            .'</svg>';
@endphp

<div id="a4-paper" class="id-card-sheet-root shrink-0" dir="rtl">
    <div class="id-card-pair">
        {{-- ==================== الوجه الأمامي ==================== --}}
        <div class="id-card-slot">
            <article class="mod-card mod-card-front" aria-label="الوجه الأمامي للبطاقة الوظيفية">
                {!! $frontWaveSvg !!}

                {{-- الترويسة العلوية البيضاء --}}
                <div class="mod-front-header">
                    <div class="mod-hdr-ar">بطاقة وظيفية</div>
                    <div class="mod-hdr-logo">
                        @if(! empty($card['has_univ_logo']) && ! empty($card['univ_logo_url']))
                            <img class="mod-hdr-shield" src="{{ $card['univ_logo_url'] }}" alt="شعار جامعة إب">
                        @endif
                        @if(! empty($card['has_univ_wordmark']) && ! empty($card['univ_wordmark_url']))
                            <img class="mod-hdr-wordmark" src="{{ $card['univ_wordmark_url'] }}" alt="جامعة إب - IBB UNIVERSITY">
                        @else
                            <span class="mod-hdr-logo-text">جامعة إب</span>
                        @endif
                    </div>
                    <div class="mod-hdr-en" dir="ltr">Emp_ID Card</div>
                </div>

                {{-- الجسم: البيانات + التوقيعات يميناً + الصورة ورمز QR يساراً --}}
                <div class="mod-front-body">
                    <div class="mod-fields">
                        <div class="mod-fields-list">
                            <div class="mod-row">
                                <div class="mod-label">
                                    <span class="mod-lbl-ar">الاسم:</span>
                                </div>
                                <div class="mod-value mod-val-name">{{ $card['full_name_ar'] }}</div>
                            </div>

                            <div class="mod-row">
                                <div class="mod-label">
                                    <span class="mod-lbl-ar">الرقم الوظيفي:</span>
                                </div>
                                <div class="mod-value mod-val-mono" dir="ltr">{{ $card['employee_number'] ?: '—' }}</div>
                            </div>

                            <div class="mod-row">
                                <div class="mod-label">
                                    <span class="mod-lbl-ar">الوظيفة:</span>
                                </div>
                                <div class="mod-value">{{ $card['position_text'] }}</div>
                            </div>

                            <div class="mod-row">
                                <div class="mod-label">
                                    <span class="mod-lbl-ar">جهة العمل:</span>
                                </div>
                                <div class="mod-value">{{ $card['workplace'] }}</div>
                            </div>
                        </div>

                        <div class="mod-front-signs" aria-label="التوقيعات الرسمية">
                            <div class="mod-sign">
                                <span class="mod-sign-line" aria-hidden="true"></span>
                                <span class="mod-sign-lbl">{{ $card['right_sign_title'] ?? 'أمين عام الجامعة' }}</span>
                            </div>
                            <div class="mod-sign">
                                <span class="mod-sign-line" aria-hidden="true"></span>
                                <span class="mod-sign-lbl">{{ $card['left_sign_title'] ?? 'رئيس الجامعة' }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="mod-media-col">
                        <div class="mod-photo-box">
                            @if($card['photo_url'])
                                <img src="{{ $card['photo_url'] }}" alt="{{ $card['full_name_ar'] }}"
                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <span class="mod-photo-fallback" style="display: none;">
                                    {!! $avatarFallbackHtml !!}
                                </span>
                            @else
                                <span class="mod-photo-fallback">
                                    {!! $avatarFallbackHtml !!}
                                </span>
                            @endif
                        </div>

                        <div class="mod-qr-box" aria-label="رمز الاستجابة السريعة">
                            {!! $card['qr_svg'] !!}
                        </div>
                    </div>
                </div>
            </article>
        </div>

        {{-- ==================== الوجه الخلفي (التحذير فقط) ==================== --}}
        <div class="id-card-slot">
            <article class="mod-card mod-card-back" aria-label="الوجه الخلفي للبطاقة الوظيفية">
                {!! $backWaveSvg !!}

                <div class="mod-back-warning">
                    <div class="mod-warn-title">تنبيه</div>
                    <p class="mod-warn-text">
                        هذه البطاقة وثيقة رسمية خاصة بكوادر جامعة إب. في حال العثور عليها أو فقدانها يُرجى إعادتها أو إبلاغ {{ $card['return_department'] }}.
                    </p>
                </div>
            </article>
        </div>
    </div>
</div>
