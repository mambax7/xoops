<?php
//
// _LANGCODE: ar
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team

$content = '
<p>
    <abbr title="eXtensible Object-Oriented Portal System">XOOPS</abbr> هو مصدر مفتوح
    نظام نشر على الويب كائني التوجه مكتوب باللغة PHP. إنها أداة مثالية ل
    تطوير مواقع الويب المجتمعية الديناميكية الصغيرة إلى الكبيرة، والبوابات الداخلية للشركة، وبوابات الشركات، ومدونات الويب، وغير ذلك الكثير.
</p>
<p>
    يتم إصدار XOOPS بموجب شروط
    <a href="https://www.gnu.org/licenses/gpl-2.0.html" rel="external">GNU الترخيص العام (GPL)</a>
    الإصدار 2 أو أحدث، وهو مجاني للاستخدام والتعديل.
    يمكنك إعادة التوزيع مجانًا طالما أنك تلتزم بشروط التوزيع الخاصة بـ GPL.
</p>
<h3>متطلبات</h3>
<ul>
    <li>WWW الخادم (<a href="https://www.apache.org/" rel="external">Apache</a>, <a href="https://www.nginx.com/" rel="external">NGINX</a>، IIS، الخ)</li>
    <li><a href="https://www.php.net/" rel="external">PHP</a> 8.4 أو أعلى، 8.5+ يوصى به</li>
    <li><a href="https://www.mysql.com/" rel="external">MySQL</a> 5.7.8 أو أعلى، 8.4.5+ يوصى به </li>
</ul>
<h3>قبل التثبيت</h3>
<ol>
    <li>قم بإعداد خادم WWW وPHP وخادم قاعدة البيانات بشكل صحيح.</li>
    <li>قم بإعداد قاعدة بيانات لموقع XOOPS الخاص بك.</li>
    <li>إعداد حساب المستخدم ومنح المستخدم حق الوصول إلى قاعدة البيانات.</li>
    <li>اجعل هذه المجلدات والملفات قابلة للكتابة: %s</li>
    <li>لاعتبارات أمنية، ننصحك بشدة بنقل الدليلين أدناه خارج <a href="https://privacyaustralia.net/phpsec/projects/guide/php-security-guide-databases-and-sql/" rel="external">جذر المستند</a> وقم بتغيير أسماء المجلدات: %s</li>
    <li>أنشئ (إذا لم تكن موجودة بالفعل) واجعل هذه الأدلة قابلة للكتابة: %s</li>
    <li>فعّل ملفات تعريف الارتباط وJavaScript في متصفحك.</li>
</ol>
<h3>ملاحظات خاصة</h3>
<ol>
    <li>قد تتطلب بعض مجموعات برامج النظام المحددة بعض التكوينات الإضافية حتى تعمل
    مع XOOPS. إذا كان أي من هذه المواضيع ينطبق على بيئتك، فيرجى الاطلاع على النص الكامل
    <a href="https://xoops.gitbook.io/xoops-install-upgrade/" rel="external">XOOPS
    دليل التثبيت</a> لمزيد من المعلومات.<br><br>

    <li><strong>SELinux</strong> الأنظمة الممكّنة (مثل <strong>CentOS</strong>  و <strong>RHEL</strong>) قد يتطلب تغييرات في سياق الأمان
    للأدلة XOOPS بالإضافة إلى أذونات الملفات العادية لجعل الأدلة قابلة للكتابة.
    راجع وثائق النظام و/أو مسؤول الأنظمة.
</ol>
';

return $content;
