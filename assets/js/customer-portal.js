
document.addEventListener('DOMContentLoaded', function () {

    const navigation = document.querySelector(
        '.woocommerce-MyAccount-navigation'
    );

    if (!navigation) {
        return;
    }

    const menu = navigation.querySelector('ul');

    if (!menu) {
        return;
    }

    const links = menu.querySelectorAll('li a');

    if (!links.length) {
        return;
    }

    const select = document.createElement('select');

    select.className = 'pt-erm-mobile-navigation';
    select.setAttribute('aria-label', 'Account navigation');

    links.forEach(function (link) {

        const option = document.createElement('option');

        option.value = link.href;
        option.textContent = link.textContent.trim();

        if (
            link.getAttribute('aria-current') === 'page' ||
            link.closest('li').classList.contains('is-active')
        ) {
            option.selected = true;
        }

        select.appendChild(option);

    });

    select.addEventListener('change', function () {

        if (select.value) {
            window.location.href = select.value;
        }

    });

    navigation.insertBefore(select, menu);
    navigation.classList.add('pt-erm-mobile-nav-ready');

});
