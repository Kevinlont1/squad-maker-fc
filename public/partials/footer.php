</main>
<footer class="site-footer">
    <div class="site-footer-inner">
        <span>Squad Maker <strong>FC</strong></span>
        <span class="dim">Leest alleen uit EA FC Ultimate Team: koopt, verkoopt of verplaatst niets.</span>
    </div>
</footer>
<script>
// Knop uitschakelen tijdens scannen/importeren/ophalen (voorkomt dubbel klikken).
// De waarde van de knop gaat via een verborgen veld mee, want een uitgeschakelde knop wordt niet verstuurd.
document.querySelectorAll('form.js-busy').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const button = event.submitter;
        if (!button) return;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = button.name;
        hidden.value = button.value;
        form.appendChild(hidden);
        button.disabled = true;
        if (button.dataset.busyText) button.textContent = button.dataset.busyText;
    });
});
</script>
</body>
</html>
