<?php
// Heading
$_['heading_title']                  = 'قسّمها';

// Text
$_['text_extension']                 = 'الإضافات';
$_['text_edit']                      = 'تعديل إعدادات قسّمها';
$_['text_success']                   = 'تم: حُفظت إعدادات قسّمها!';
$_['text_sandbox']                   = 'البيئة التجريبية';
$_['text_production']                = 'البيئة الفعلية';
$_['text_test_success']              = 'تم الاتصال بـ%s. عدد الطلبات في هذا الحساب: %d.';
$_['text_keep']                      = 'المحفوظ: %s. اتركه فارغًا للإبقاء عليه.';
$_['text_https_warning']             = 'رابط المتجر ليس HTTPS. لا تعيد قسّمها المتسوق إلا إلى روابط HTTPS (يُقبل HTTP لـlocalhost فقط).';
$_['text_status_result']             = 'حالة الطلب في قسّمها: %s. المُحصَّل %s، المُسترد %s، القابل للاسترداد %s.';
$_['text_fulfilled_success']         = 'تم تأكيد تنفيذ الطلب في قسّمها.';
$_['text_refund_success']            = 'أُرسل طلب استرداد بقيمة %s إلى قسّمها.';
$_['text_history_fulfilled']         = 'تم تنفيذ الطلب في قسّمها (الطلب %s).';
$_['text_history_refunded']          = 'استُرد %s عبر قسّمها (الطلب %s؛ إجمالي المسترد %s).';
$_['text_order_id']                  = 'طلب قسّمها';
$_['text_reference']                 = 'المرجع المُرسل';
$_['text_qasimha_status']            = 'آخر حالة معروفة';
$_['text_fulfilled']                 = 'تم التنفيذ';
$_['text_yes']                       = 'نعم';
$_['text_no']                        = 'لا';
$_['text_environment']               = 'البيئة';
$_['text_refund']                    = 'استرداد';

// Tab
$_['tab_general']                    = 'عام';
$_['tab_keys']                       = 'مفاتيح API';
$_['tab_statuses']                   = 'حالات الطلب';
$_['tab_widget']                     = 'الأداة';

// Entry
$_['entry_status']                   = 'الحالة';
$_['entry_environment']              = 'البيئة';
$_['entry_sandbox_secret_key']       = 'المفتاح السري التجريبي';
$_['entry_production_secret_key']    = 'المفتاح السري الفعلي';
$_['entry_publishable_key']          = 'المفتاح العام';
$_['entry_webhook_secret']           = 'سر الـWebhook';
$_['entry_webhook_url']              = 'رابط الـWebhook';
$_['entry_order_status_pending']     = 'بانتظار إتمام الدفع';
$_['entry_order_status_confirmed']   = 'تم تأكيد الدفع';
$_['entry_order_status_fulfilled']   = 'تم التنفيذ';
$_['entry_order_status_refunded']    = 'مُسترد بالكامل';
$_['entry_order_status_voided']      = 'مُلغى';
$_['entry_order_status_declined']    = 'مرفوض';
$_['entry_min_total']                = 'الحد الأدنى للإجمالي';
$_['entry_max_total']                = 'الحد الأقصى للإجمالي';
$_['entry_widget_product']           = 'الإظهار في صفحات المنتجات';
$_['entry_widget_cart']              = 'الإظهار في صفحة السلة';
$_['entry_widget_product_selector']  = 'موضع الأداة في صفحة المنتج';
$_['entry_widget_cart_selector']     = 'موضع الأداة في صفحة السلة';
$_['entry_debug']                    = 'سجل التصحيح';
$_['entry_sort_order']               = 'ترتيب الفرز';
$_['entry_refund_amount']            = 'المبلغ';
$_['entry_refund_reason']            = 'السبب';

// Help
$_['help_environment']               = 'تستخدم البيئة التجريبية مفتاح sk_test_ ولا تحرّك أي أموال؛ وتستخدم البيئة الفعلية مفتاح sk_live_.';
$_['help_secret_key']                = 'من بوابة التاجر، الإعدادات ← مفاتيح API. يُحفظ في إعدادات المتجر ولا يُعرض كاملًا مرة أخرى.';
$_['help_publishable_key']           = 'pk_test_ أو pk_live_. المفتاح الوحيد الذي يصل إلى متصفح المتسوق؛ وهو ما يشغّل أداة الأقساط.';
$_['help_webhook_secret']            = 'سجّل رابط الـWebhook أدناه في بوابة التاجر والصق السر الذي تعرضه هنا. تُرفض أي إشعارات بدون توقيع صحيح.';
$_['help_webhook_url']               = 'سجّل هذا الرابط في بوابة التاجر لتصل إلى المتجر عمليات الاسترداد والإلغاء التي تتم خارجه.';
$_['help_statuses']                  = 'تنتقل الطلبات إلى هذه الحالات وفق ما تُبلغ به قسّمها. لا يُعدّ الطلب مدفوعًا إلا بعد أن تعيد الإضافة قراءته من قسّمها وتجده مؤكدًا بالمرجع والإجمالي نفسيهما.';
$_['help_total']                     = 'تُعرض قسّمها فقط عندما يكون إجمالي السلة بالريال ضمن هذا النطاق. اترك 0 لعدم التحديد؛ وتبقى حدود المنصة سارية.';
$_['help_widget']                    = 'تضع ملخص الأقساط بعد أول عنصر يطابق أحد محددات CSS هذه، بالترتيب من اليسار إلى اليمين (افصل البدائل بـ||). تعرض الأداة رمز الريال والخطط التي تعيدها قسّمها ولا تحسب أي قسط بنفسها.';
$_['help_debug']                     = 'يكتب كل خطوة في storage/logs/qasimha.log. لا تُكتب المفاتيح ولا بيانات العملاء أبدًا.';
$_['help_refund']                    = 'تُرسل عمليات الاسترداد إلى قسّمها أولًا؛ ولا يُحدَّث سجل الطلب إلا بعد قبول قسّمها للاسترداد.';

// Button
$_['button_test']                    = 'اختبار الاتصال';
$_['button_fulfill']                 = 'تأكيد التنفيذ في قسّمها';
$_['button_refund']                  = 'استرداد عبر قسّمها';
$_['button_check']                   = 'التحقق من الحالة';

// Error
$_['error_permission']               = 'تحذير: ليست لديك صلاحية تعديل إعدادات قسّمها!';
$_['error_warning']                  = 'تحذير: يرجى مراجعة النموذج بعناية!';
$_['error_environment']              = 'اختر البيئة التجريبية أو الفعلية.';
$_['error_secret_key_format']        = 'يبدأ المفتاح السري بـsk_test_ أو sk_live_ ويحتوي على أحرف وأرقام فقط.';
$_['error_secret_key_env']           = 'هذا المفتاح يخص البيئة الأخرى.';
$_['error_secret_key_required']      = 'يلزم مفتاح سري للبيئة المختارة ما دامت الإضافة مفعّلة.';
$_['error_publishable_key']          = 'يبدأ المفتاح العام بـpk_test_ أو pk_live_.';
$_['error_publishable_key_env']      = 'المفتاح العام يخص البيئة الأخرى.';
$_['error_amount']                   = 'أدخل رقمًا موجبًا أو 0.';
$_['error_min_max']                  = 'يجب ألا يقل الحد الأقصى عن الحد الأدنى.';
$_['error_selector']                 = 'محدد الموضع طويل جدًا.';
$_['error_test_auth']                = 'رفضت قسّمها المفتاح. تحقق من المفتاح والبيئة.';
$_['error_test_config']              = 'الإعدادات: %s';
$_['error_test_failed']              = 'تعذر الوصول إلى قسّمها (%s).';
$_['error_order_missing']            = 'لا يوجد دفع عبر قسّمها لهذا الطلب.';
$_['error_already_fulfilled']        = 'سبق تأكيد تنفيذ هذا الطلب في قسّمها.';
$_['error_refund_amount']            = 'أدخل مبلغ استرداد بخانتين عشريتين على الأكثر.';
$_['error_api']                      = 'لم تقبل قسّمها الطلب (%s).';
$_['error_api_message']              = 'لم تقبل قسّمها الطلب: %s — %s';
