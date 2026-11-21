<?php

// _LANGCODE: ar
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team

define('_XOOPS_SMARTY4_MIGRATION', 'ترحيل XOOPS إلى Smarty4');

define('_XOOPS_SMARTY4_SCANNER_RESULTS', 'نتائج الفحص');
define('_XOOPS_SMARTY4_SCANNER_RUN', 'تشغيل الفحص');
define('_XOOPS_SMARTY4_SCANNER_END', 'إنهاء الفحص');
define('_XOOPS_SMARTY4_SCANNER_RULE', 'القاعدة');
define('_XOOPS_SMARTY4_SCANNER_MATCH', 'التطابق');
define('_XOOPS_SMARTY4_SCANNER_FILE', 'الملف');
define('_XOOPS_SMARTY4_SCANNER_FIXED', 'عدد التصحيحات');
define('_XOOPS_SMARTY4_SCANNER_MANUAL_REVIEW', 'مراجعة يدوية مطلوبة');
define('_XOOPS_SMARTY4_SCANNER_NOT_WRITABLE', 'غير قابل للكتابة');

define('_XOOPS_SMARTY4_RESCAN_OPTIONS', 'خيارات إعادة الفحص');

define('_XOOPS_SMARTY4_FIX_BUTTON', 'انقر على مربع "نعم" أدناه ثم اضغط على زر تشغيل الفحص لمحاولة تصحيح أي مشكلات تم العثور عليها تلقائيًا.');
define('_XOOPS_SMARTY4_SCANNER_MARK_COMPLETE', 'تمييز كمكتمل');

define('_XOOPS_SMARTY4_TEMPLATE_DIR', 'دليل القوالب (اختياري)');
define('_XOOPS_SMARTY4_TEMPLATE_EXT', 'امتداد القالب (اختياري)');

define(
    '_XOOPS_SMARTY4_SCANNER_OFFER',
    <<<'EOT'
<h3>يقدم XOOPS 2.7.0 تغييرًا كبيرًا: Smarty 4</h3>

<p>لسوء الحظ، قد يؤدي هذا التغيير إلى تعطيل بعض المواضيع القديمة. لذلك، قبل متابعة الترقية، يرجى التأكد من اتباع الخطوات التالية:

<li>قم بتشغيل preflight.php للتحقق من وجود أي سمات أو قوالب وحدات قديمة.</li>
<li>إذا تم التعرف على أية مشكلات، فراجع هذا المستند لفهم التعديلات اللازمة قبل متابعة الترقية.</li>
<li>بعد إجراء التغييرات المطلوبة، قم بتشغيل preflight.php مرة أخرى.</li>
<li>إذا لم تكن هناك أية مشكلات أخرى، فيمكنك بدء عملية الترقية.</li>
</p>
EOT,
);

//2.7.1 backfilled translations
define('_XOOPS_SMARTY4_SCANNER_AUTOFIX', 'يمكن إصلاحه تلقائيًا: ستتم إعادة تسمية متغير عنصر foreach بإضافة "_item" (مثال: "foo" تصبح "foo_item").');
