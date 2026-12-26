<?php

namespace App\Http\Controllers;

use App\Rules\ValidFileSignature;
use App\Services\EmployeeImportService;
use App\Services\XlsxSpreadsheetService;
use Illuminate\Http\Request;

class EmployeeImportController extends Controller
{
    public function __construct(
        private readonly EmployeeImportService $importService,
        private readonly XlsxSpreadsheetService $spreadsheet
    ) {}

    /**
     * شاشة بوابة الاستيراد التفاعلية من ملفات Excel
     */
    public function index()
    {
        $this->authorizeSystemOwner();

        return view('employees.import');
    }

    /**
     * تنزيل قالب Excel (.xlsx) القياسي للاستيراد المسبق المطابق لقاعدة بيانات الكادر الأكاديمي (44 عموداً)
     */
    public function template()
    {
        $this->authorizeSystemOwner();

        $sampleRows = [
            [
                '1',                                 // م
                'د. محمد أحمد يحيى السعيدي',         // الاسم
                'ذكر',                               // الجنس
                '1982-05-14',                        // تاريخ الميلاد
                'إب',                                // محل الميلاد
                'مثبت',                              // الموقف الوظيفي
                '0102030405',                        // الرقم الوطني
                'EMP-2026-101',                      // الرقم الوظيفي
                'يصرف',                              // الحالة بكشف الراتب
                'عضو هيئة تدريس',                    // الوظيفة بكشف الراتب
                'الأولى',                            // الدرجة بكشف الراتب
                '2008-09-01',                        // تاريخ التعيين بالوظيفة لاول مرة
                'جامعة إب',                          // الجهة المعين بها
                '2012-09-01',                        // تاريخ التعين بالجامعة اكاديمي
                'بكالوريوس',                         // المؤهل عند التعيين بالجامعة اكاديمي
                'معيد',                              // الدرجة المعين فيها
                'كلية الهندسة وتقنية المعلومات',     // الجهة
                'قسم علوم الحاسوب',                  // الادارة/القسم
                'أستاذ مساعد',                       // الدرجة الحالية
                'موجود',                             // الوضع الحالي
                'علوم حاسوب',                        // تخصص بك
                'جيد جداً',                          // تقدير بك
                '2005-07-01',                        // تاريخ بك
                'جامعة إب',                          // جامعة بك
                'اليمن',                             // الدولة بك
                'هندسة برمجيات',                     // تخصص مج
                '2011-06-15',                        // تاريخ مج
                'جامعة القاهرة',                     // جامعة مج
                'مصر',                               // الدولة مج
                'الذكاء الاصطناعي',                  // تخصص دك
                '2018-04-20',                        // تاريخ دك
                'الجامعة الأردنية',                  // جامعة دك
                'الأردن',                            // الدولة دك
                '777123456',                         // رقم التليفون
                'EMP-2026-101.pdf',                  // اسم الملف الالكتروني
                '',                                  // الرابط
                'إب',                                // محل الميلاد
                'EMP-2026-101',                      // اسم ملف الربط التلقائي
                '2025-14',                           // رقم اخر قرار
                'قرار إيفاد للدراسة',                // نوعة
                '2025-02-01',                        // تاريخ صدوره
                '2026-02-01',                        // تاريخ انتهائه
                'سارٍ',                              // حالة القرار
                'بيانات تجريبية مطابقة لترتيب الأعمدة', // ملاحظات
            ],
        ];

        return $this->spreadsheet->downloadGroupedXlsx(
            'uas_academic_staff_import_template.xlsx',
            EmployeeImportService::TEMPLATE_GROUP_ROWS,
            EmployeeImportService::TEMPLATE_HEADERS,
            $sampleRows,
            'الكادر الاكاديمي'
        );
    }

    /**
     * رفع الملف وتحليله مسبقاً وعرض جدول المعاينة والأخطاء قبل الالتزام بالحفظ
     */
    public function preview(Request $request)
    {
        $user = $this->authorizeSystemOwner();

        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240', new ValidFileSignature(['xlsx', 'csv', 'txt'])],
            'mode' => 'required|in:skip_existing,update_existing',
            'default_staff_type' => 'nullable|in:,academic,administrative,dual,hourly',
        ], [
            'excel_file.required' => 'يرجى اختيار ملف Excel (.xlsx) أو CSV للاستيراد.',
            'excel_file.mimes' => 'صيغة الملف غير مدعومة، الصيغ المقبولة: .xlsx أو .csv (ملفات .xlsm غير مسموح بها).',
        ]);

        $file = $request->file('excel_file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        if ($ext === 'xlsm') {
            return back()->withErrors([
                'excel_file' => 'ملفات Excel التي تحتوي على وحدات ماكرو (.xlsm) غير مسموح باستيرادها لأسباب أمنية.',
            ]);
        }

        $defaultLabel = match ((string) $request->input('default_staff_type')) {
            'academic' => 'أكاديمي',
            'administrative' => 'إداري',
            'dual' => 'مزدوج',
            'hourly' => 'متعاقد بالساعة',
            default => '',
        };

        try {
            $preview = $this->importService->analyze(
                $file->getRealPath(),
                $ext,
                $user,
                (string) $request->input('mode', 'skip_existing'),
                $defaultLabel
            );
        } catch (\Throwable $e) {
            $safeMsg = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException || ! app()->environment('production'))
                ? $e->getMessage()
                : 'تعذر تحليل ملف الاستيراد؛ يرجى التحقق من صيغة الملف وسلامة الأعمدة.';

            return back()->withErrors(['excel_file' => $safeMsg]);
        }

        return view('employees.import', [
            'preview' => $preview,
            'uploadedFilename' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * اعتماد وحفظ الصفوف الصالحة داخل قاعدة البيانات ذرياً
     */
    public function commit(Request $request)
    {
        @set_time_limit(300);
        $user = $this->authorizeSystemOwner();

        $request->validate([
            'import_token' => 'required|uuid',
            'chunk_size' => 'nullable|integer|min:1|max:100',
        ]);

        $token = (string) $request->input('import_token');

        if ($request->boolean('chunk') || $request->expectsJson()) {
            $chunkSize = max(1, min(100, (int) $request->input('chunk_size', 25)));

            try {
                $result = $this->importService->commit($token, $user, $chunkSize);
            } catch (\Throwable $e) {
                $safeMsg = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException || ! app()->environment('production'))
                    ? $e->getMessage()
                    : 'تعذر إتمام دفعة الاستيراد بسبب خطأ داخلي؛ يرجى مراجعة سجلات النظام.';

                return response()->json([
                    'ok' => false,
                    'message' => $safeMsg,
                ], 422);
            }

            $message = null;
            if (! empty($result['done'])) {
                $message = "اكتمل الاستيراد بنجاح: تمت إضافة {$result['created']} كادراً، وتحديث {$result['updated']}، وتخطي {$result['skipped']} سجل.";
                if (($result['warnings'] ?? 0) > 0) {
                    $message .= " (تمت معالجة {$result['warnings']} ملاحظة بيانات تلقائياً مثل المتطلبات السابقة الناقصة أو تعارض التواريخ).";
                }
            }

            return response()->json(array_merge([
                'ok' => true,
                'message' => $message,
                'redirect_url' => route('employees.index'),
            ], $result));
        }

        $result = $this->importService->commit($token, $user);

        $message = "اكتمل الاستيراد بنجاح: تمت إضافة {$result['created']} كادراً، وتحديث {$result['updated']}، وتخطي {$result['skipped']} سجل.";
        if (($result['warnings'] ?? 0) > 0) {
            $message .= " (تمت معالجة {$result['warnings']} ملاحظة بيانات تلقائياً مثل المتطلبات السابقة الناقصة أو تعارض التواريخ).";
        }

        return redirect()->route('employees.index')
            ->with('success', $message);
    }
}
