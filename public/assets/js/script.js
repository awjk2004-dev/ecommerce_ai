// assets/js/script.js - ملف JavaScript

// دالة لإضافة منتج للسلة عبر AJAX
function addToCart(productId) {
    fetch(`cart.php?add=${productId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Cart request failed');
            }
            showNotification('✅ تم إضافة المنتج إلى السلة');
        })
        .catch(() => {
            showNotification('Unable to update your cart. Please try again.', 'danger');
        });
}

// دالة لعرض إشعار
function showNotification(message, type = 'success') {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} position-fixed top-0 end-0 m-3`;
    alertDiv.style.zIndex = '9999';
    alertDiv.textContent = message;
    document.body.appendChild(alertDiv);
    
    setTimeout(() => {
        alertDiv.remove();
    }, 3000);
}

// دالة لتأكيد حذف منتج
function confirmDelete(productName) {
    return confirm(`هل أنت متأكد من حذف المنتج "${productName}"؟`);
}

// دالة لتحديث الكمية تلقائياً
function updateQuantity(input) {
    const form = input.closest('form');
    if (form) {
        form.submit();
    }
}

// تحسين تجربة المستخدم - إظهار رسائل عند التركيز على الحقول
document.addEventListener('DOMContentLoaded', function() {
    // إضافة تأثيرات على حقول الإدخال
    const inputs = document.querySelectorAll('input, textarea, select');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.parentElement.classList.add('focused');
        });
        input.addEventListener('blur', function() {
            this.parentElement.classList.remove('focused');
        });
    });
    
    // تحسين زر "أضف للسلة"
    const addButtons = document.querySelectorAll('a[href*="cart.php?add="]');
    addButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            // إذا كان الزر يحتوي على class خاص، نمنع السلوك الافتراضي
            if (this.classList.contains('ajax-add')) {
                e.preventDefault();
                const url = this.getAttribute('href');
                const productId = url.split('=')[1];
                addToCart(productId);
            }
        });
    });
});

console.log('متجر الذكاء الاصطناعي - مشروع تخرج');
console.log('مدعوم بـ Gemini AI');