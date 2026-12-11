
// WARECART LIGHT / DARK THEME

(function () {
    const savedTheme = localStorage.getItem('warecart_theme') || 'light';

    document.documentElement.setAttribute('data-theme', savedTheme);
})();

document.addEventListener('DOMContentLoaded', function () {

    const themeButton = document.getElementById('themeToggle');

    if (!themeButton) return;

    function updateThemeButton() {
        const currentTheme = document.documentElement.getAttribute('data-theme');

        if (currentTheme === 'dark') {
            themeButton.innerHTML = '☀️ Light Mode';
        } else {
            themeButton.innerHTML = '🌙 Dark Mode';
        }
    }

    updateThemeButton();

    themeButton.addEventListener('click', function () {

        const currentTheme = document.documentElement.getAttribute('data-theme');

        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

        document.documentElement.setAttribute('data-theme', newTheme);

        localStorage.setItem('warecart_theme', newTheme);

        updateThemeButton();
    });

});
