
        </main>
    </div>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (sidebar) sidebar.classList.toggle('-translate-x-full');
    if (backdrop) backdrop.classList.toggle('hidden');
}

/**
 * Formatter nominal Rupiah.
 * Tampilan: 6000000 menjadi 6.000.000
 * Nilai saat form dikirim: 6000000
 */
(function () {
    function formatMoney(value) {
        const digits = String(value).replace(/\D/g, '');

        if (!digits) return '';

        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    document.addEventListener('input', function (event) {
        const input = event.target;

        if (!input.matches('.js-money-input')) return;

        const oldValue = input.value;
        const cursorPosition = input.selectionStart ?? oldValue.length;

        const digitsBeforeCursor = oldValue
            .slice(0, cursorPosition)
            .replace(/\D/g, '').length;

        const formattedValue = formatMoney(oldValue);
        input.value = formattedValue;

        let newPosition = 0;
        let digitCount = 0;

        while (
            newPosition < formattedValue.length &&
            digitCount < digitsBeforeCursor
        ) {
            if (/\d/.test(formattedValue[newPosition])) {
                digitCount++;
            }

            newPosition++;
        }

        input.setSelectionRange(newPosition, newPosition);
    });

    document.addEventListener('submit', function (event) {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) return;

        form.querySelectorAll('.js-money-input').forEach(function (input) {
            input.value = input.value.replace(/\./g, '');
        });
    }, true);
})();
</script>
</body>
</html>
