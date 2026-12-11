// assets/js/script.js - Storefront interactions

// Add a product to the cart through AJAX.
function addToCart(productId) {
    const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';
    fetch('cart.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({add: productId, csrf_token: csrfToken})
    })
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

// Display a notification.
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

// Confirm product deletion.
function confirmDelete(productName) {
    return confirm(`هل أنت متأكد من حذف المنتج "${productName}"؟`);
}

// Update the quantity automatically.
function updateQuantity(input) {
    const form = input.closest('form');
    if (form) {
        form.submit();
    }
}

// Improve the user experience by highlighting focused form fields.
document.addEventListener('DOMContentLoaded', function() {
    // Add focus effects to form fields.
    const inputs = document.querySelectorAll('input, textarea, select');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.parentElement.classList.add('focused');
        });
        input.addEventListener('blur', function() {
            this.parentElement.classList.remove('focused');
        });
    });
    
    // Enhance the Add to Cart button.
    const addButtons = document.querySelectorAll('a[href*="cart.php?add="]');
    addButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            // Prevent the default action for buttons with the AJAX class.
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