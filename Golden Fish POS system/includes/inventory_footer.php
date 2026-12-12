    </main>
</div>
<script>
document.querySelectorAll('.row-action').forEach(function (button) {
    button.addEventListener('click', function () { document.getElementById(button.dataset.dialog).showModal(); });
});
document.querySelectorAll('.close-dialog').forEach(function (button) {
    button.addEventListener('click', function () { button.closest('dialog').close(); });
});
</script>
</body>
</html>
