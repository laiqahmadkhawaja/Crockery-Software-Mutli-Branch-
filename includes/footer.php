        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('select.form-select:not(.no-search)').forEach(function (el) {
        if (el.tomselect) return;
        new TomSelect(el, {
            create: false,
            allowEmptyOption: true,
            dropdownParent: 'body',
            onChange: function () {
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });
});
</script>
</body>
</html>
