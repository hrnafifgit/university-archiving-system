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
        return view('employees.import');
    }

    /**
     * تنزيل قالب Excel (.xlsx) القياسي للاستيراد المسبق
     */
    public function template()
    {
        $sampleRows = [
            [
                'EMP-2026-101',
                'د. محمد أحمد يحيى السعيدي',
                '0102030405',
                'ذكر',
                'أكاديمي',
                'كلية الهندسة وتقنية المعلومات',
                'قسم علوم الحاسوب',
                'أستاذ مساعد',
                'مثبت',
                'موجود',
                'عضو هيئة تدريس',
                'الثانية',
                '2018-09-01',
                '777123456',
                'نظم المعلومات وهندسة البرمجيات',
                'يصرف',
            ],
        ];

        return $this->spreadsheet->downloadXlsx(
            'uas_employees_import_template.xlsx',
            EmployeeImportService::TEMPLATE_HEADERS,
            $sampleRows,
            'قالب استيراد الكادر'
        );
    }

    /**
     * رفع الملف وتحليله مسبقاً وعرض جدول المعاينة والأخطاء قبل الالتزام بالحفظ
     */
    public function preview(Request $request)
    {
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
                $this->currentUser(),
                (string) $request->input('mode', 'skip_existing'),
                $defaultLabel
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['excel_file' => $e->getMessage()]);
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
        $request->validate([
            'import_token' => 'required|uuid',
        ]);

        $user = $this->currentUser();
        if (! $user) {
            abort(403);
        }

        $result = $this->importService->commit((string) $request->input('import_token'), $user);

        return redirect()->route('employees.index')
            ->with('success', "اكتمل الاستيراد بنجاح: تمت إضافة {$result['created']} كادراً، وتحديث {$result['updated']}، وتخطي {$result['skipped']} سجل.");
    }
}
