@php
    $card = $idCardData;
    $cardThemeClass = ! empty($card['is_academic']) ? 'is-academic' : 'is-admin';
@endphp

<div id="a4-paper" class="id-card-sheet-root shrink-0" dir="rtl">
    <div class="id-card-pair">
        {{-- ==================== الوجه الأمامي — هوية جامعة إب ==================== --}}
        <div class="id-card-slot">
            <div class="id-card-slot-label print:hidden">الوجه الأمامي</div>
            <article class="ibb-card ibb-card-front {{ $cardThemeClass }}" aria-label="الوجه الأمامي للبطاقة الوظيفية">
                @if($card['has_yemen_emblem'] && $card['yemen_emblem_url'])
                    <div class="ibb-card-watermark" aria-hidden="true">
                        <img src="{{ $card['yemen_emblem_url'] }}" alt="">
                    </div>
                @endif

                {{-- شريط الهوية الرسمي لجامعة إب --}}
                <div class="ibb-front-band">
                    <div class="ibb-brand-group">
                        @if(! empty($card['has_univ_logo']) && ! empty($card['univ_logo_url']))
                            <div class="ibb-logo-badge">
                                <img src="{{ $card['univ_logo_url'] }}" alt="شعار جامعة إب">
                            </div>
                        @endif
                        <div class="ibb-brand-text">
                            <div class="ibb-brand-ar">جامعة إب</div>
                            <div class="ibb-brand-en" dir="ltr">IBB UNIVERSITY</div>
                        </div>
                    </div>
                    <div class="ibb-type-pill">
                        {{ ! empty($card['is_academic']) ? 'كادر أكاديمي' : 'كادر إداري' }}
                    </div>
                </div>
                <div class="ibb-gold-bar" aria-hidden="true"></div>

                {{-- الجسم الرئيسي: البيانات الأساسية + الصورة الشخصية --}}
                <div class="ibb-front-body">
                    <div class="ibb-fields">
                        <div class="ibb-field ibb-field-name">
                            <span class="ibb-lbl">الاسم</span>
                            <span class="ibb-val ibb-val-name">{{ $card['full_name_ar'] }}</span>
                        </div>
                        <div class="ibb-field">
                            <span class="ibb-lbl">جهة العمل</span>
                            <span class="ibb-val">{{ $card['workplace'] }}</span>
                        </div>
                        <div class="ibb-field">
                            <span class="ibb-lbl">الوظيفة</span>
                            <span class="ibb-val">{{ $card['position_text'] }}</span>
                        </div>
                        <div class="ibb-field">
                            <span class="ibb-lbl">الرقم الوظيفي</span>
                            <span class="ibb-val ibb-val-num" dir="ltr">{{ $card['employee_number'] ?: '—' }}</span>
                        </div>
                    </div>

                    <div class="ibb-photo-frame">
                        @if($card['photo_url'])
                            <img src="{{ $card['photo_url'] }}" alt="{{ $card['full_name_ar'] }}"
                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <span class="ibb-photo-fallback" style="display: none;">
                                <i class="fa-solid fa-user-tie"></i>
                            </span>
                        @else
                            <span class="ibb-photo-fallback">
                                <i class="fa-solid fa-user-tie"></i>
                            </span>
                        @endif
                    </div>
                </div>

                {{-- التوقيعات الرسمية الهادئة --}}
                <div class="ibb-front-signs">
                    <div class="ibb-sign">
                        <span class="ibb-sign-line"></span>
                        <span class="ibb-sign-lbl">{{ $card['right_sign_title'] }}</span>
                    </div>
                    <div class="ibb-sign">
                        <span class="ibb-sign-line"></span>
                        <span class="ibb-sign-lbl">{{ $card['left_sign_title'] }}</span>
                    </div>
                </div>
            </article>
        </div>

        {{-- ==================== الوجه الخلفي — هوية جامعة إب + PDF417 مشفّر ==================== --}}
        <div class="id-card-slot">
            <div class="id-card-slot-label print:hidden">الوجه الخلفي</div>
            <article class="ibb-card ibb-card-back {{ $cardThemeClass }}" aria-label="الوجه الخلفي للبطاقة الوظيفية">
                @if($card['has_yemen_emblem'] && $card['yemen_emblem_url'])
                    <div class="ibb-card-watermark" aria-hidden="true">
                        <img src="{{ $card['yemen_emblem_url'] }}" alt="">
                    </div>
                @endif

                <div class="ibb-back-band">
                    <span>الجمهورية اليمنية — جامعة إب</span>
                    <span class="ibb-back-band-tag">بطاقة وظيفية</span>
                </div>
                <div class="ibb-gold-bar" aria-hidden="true"></div>

                <div class="ibb-back-body">
                    <div class="ibb-meta-strip">
                        <div class="ibb-meta-cell">
                            <span class="ibb-meta-lbl">جهة الإصدار</span>
                            <span class="ibb-meta-val">{{ $card['issuing_authority'] ?? 'جامعة إب' }}</span>
                        </div>
                        <div class="ibb-meta-cell">
                            <span class="ibb-meta-lbl">تاريخ الإصدار</span>
                            <span class="ibb-meta-val ibb-mono" dir="ltr">{{ $card['issue_date'] ?? now()->format('Y/m/d') }}</span>
                        </div>
                        <div class="ibb-meta-cell">
                            <span class="ibb-meta-lbl">تاريخ الإنتهاء</span>
                            <span class="ibb-meta-val ibb-mono" dir="ltr">{{ $card['expiry_date'] ?? now()->addYears(3)->format('Y/m/d') }}</span>
                        </div>
                    </div>

                    <div class="ibb-back-note">
                        وثيقة رسمية صادرة عن جامعة إب — عند الفقدان يُرجى إبلاغ {{ $card['return_department'] }}.
                    </div>

                    <div class="ibb-pdf417-frame" aria-label="باركود PDF417 مشفّر">
                        {!! $card['barcode_svg'] !!}
                    </div>

                    <div class="ibb-back-footer">
                        <span class="ibb-foot-emp ibb-mono" dir="ltr">{{ $card['barcode_value'] }}</span>
                        <span class="ibb-foot-ver ibb-mono" dir="ltr">{{ $card['verification_code'] ?? '' }}</span>
                    </div>
                </div>
            </article>
        </div>
    </div>

    <div class="id-card-print-hint print:hidden">
        المقاس الفيزيائي الرسمي عند الطباعة: <strong>85.6 × 53.98 مم</strong> — باركود <strong>PDF417</strong> مشفّر بتقنية <strong>AES-256-GCM</strong>
    </div>
</div>
