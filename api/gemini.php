<?php
// api/gemini.php
// دالة للتواصل مع Gemini API

require_once __DIR__ . '/../config/database.php';

/**
 * دالة لإرسال طلب إلى Gemini API
 * @param string $prompt النص المراد إرساله
 * @return string رد Gemini
 */
function callGemini($prompt) {
    $apiKey = GEMINI_API_KEY;
    
    // التحقق من وجود المفتاح
    if (empty($apiKey)) {
        return "⚠️ يرجى إضافة مفتاح Gemini API في ملف config/database.php";
    }
    
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent?key=" . rawurlencode($apiKey);
    
    $data = [
        "contents" => [
            [
                "parts" => [
                    ["text" => $prompt]
                ]
            ]
        ],
        "generationConfig" => [
            "temperature" => 0.7,
            "maxOutputTokens" => 500
        ]
    ];
    
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($payload === false) {
        return '⚠️ تعذر تجهيز طلب الذكاء الاصطناعي.';
    }

    $response = false;
    $httpCode = 0;
    $error = '';
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_ENCODING => ''
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response !== false && $httpCode >= 200) {
            break;
        }
    }
    
    if ($error || $response === false) {
        if (strpos($error, 'timed out') !== false || strpos($error, 'Timeout') !== false) {
            return '⚠️ خدمة Gemini تأخرت في الرد. أعد المحاولة بعد لحظات.';
        }
        return '⚠️ تعذر الاتصال بخدمة Gemini حاليًا.';
    }
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $result = json_decode($response, true);
        if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
            return $result['candidates'][0]['content']['parts'][0]['text'];
        } else {
            return "⚠️ رد Gemini غير متوقع.";
        }
    } else {
        $result = json_decode($response, true);
        $message = $result['error']['message'] ?? 'تعذر الاتصال بخدمة Gemini';
        if ($httpCode === 429) {
            return '⚠️ تم الوصول إلى الحد المجاني لـ Gemini مؤقتًا. انتظر قليلًا ثم أعد المحاولة أو فعّل الفوترة في Google AI Studio.';
        }
        return "⚠️ Gemini رفض الطلب (HTTP $httpCode): " . $message;
    }
}

/**
 * دالة لتحليل المشاعر باستخدام Gemini
 * @param string $comment نص التعليق
 * @return string positive, negative, أو neutral
 */
function analyzeSentiment($comment) {
    $prompt = "قم بتحليل المشاعر في النص التالي وحدد إذا كان إيجابياً أم سلبياً أم محايداً. أجب فقط بكلمة واحدة: positive, negative, أو neutral.\nالنص: $comment";
    
    $result = callGemini($prompt);
    $result = strtolower(trim($result));
    
    // التأكد من النتيجة صحيحة
    if (in_array($result, ['positive', 'negative', 'neutral'])) {
        return $result;
    }
    
    // إذا كانت النتيجة غير واضحة، نحاول استخراجها من النص
    if (strpos($result, 'positive') !== false) return 'positive';
    if (strpos($result, 'negative') !== false) return 'negative';
    if (strpos($result, 'neutral') !== false) return 'neutral';
    
    return 'neutral'; // القيمة الافتراضية
}

/**
 * دالة لتحسين وصف المنتج
 * @param string $currentDescription الوصف الحالي
 * @return string الوصف المحسن
 */
function improveProductDescription($currentDescription) {
    $prompt = "أنت كاتب محتوى لمتجر إلكتروني. اكتب وصفًا تسويقيًا عربيًا واحدًا ونهائيًا لهذا المنتج فقط. "
        . "لا تكتب عدة خيارات، ولا تضع عنوانًا، ولا تقل (إليك عدة خيارات)، ولا تستخدم markdown أو نقاطًا. "
        . "اكتب فقرة واحدة من جملتين إلى ثلاث جمل، واضحة ومقنعة، ولا تضف مواصفات غير موجودة في الوصف.\n"
        . "الوصف الحالي: " . $currentDescription;
    $result = callGemini($prompt);
    $result = preg_replace('/^\s*(إليك عدة خيارات.*?:|خيارات وصف.*?:|الوصف المحسن:?|الوصف المقترح:?)\s*/u', '', $result);
    return trim($result);
}

/**
 * دالة لتوليد كلمات بحث بديلة
 * @param string $searchQuery كلمة البحث الأصلية
 * @return string كلمات بحث مقترحة
 */
function suggestSearchKeywords($searchQuery) {
    $prompt = "قم بتوليد 3 كلمات بحث بديلة باللغة العربية عن: $searchQuery. أجب فقط بالكلمات مفصولة بفواصل.";
    return callGemini($prompt);
}
?>