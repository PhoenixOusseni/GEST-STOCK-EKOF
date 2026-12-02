<script>
    let articleIndex = parseInt(document.getElementById('bon-form').dataset.lineCount, 10) || 1;

    function initSelect2Client(el) {
        $(el || '.select2-client').select2({
            width: '100%',
            placeholder: 'Rechercher un client...',
            allowClear: true,
            ajax: {
                url: '{{ route('clients.search') }}',
                dataType: 'json',
                delay: 250,
                data: params => ({ search: params.term }),
                processResults: data => ({
                    results: data.map(c => ({ id: c.id, text: c.raison_sociale || c.nom }))
                })
            }
        });
    }

    function initSelect2Article(el) {
        $(el).select2({
            width: '100%',
            placeholder: 'Rechercher un article...',
            allowClear: true,
            ajax: {
                url: '{{ route('articles.search') }}',
                dataType: 'json',
                delay: 250,
                data: params => ({ search: params.term }),
                processResults: data => ({
                    results: data.map(a => ({
                        id: a.id,
                        text: a.designation + ' (' + a.code + ')'
                    }))
                })
            }
        });
    }

    function addArticleEvents(row) {
        const quantiteInput = row.querySelector('.quantite-input');
        quantiteInput.addEventListener('input', updateTotal);
    }

    function updateTotal() {
        let total = 0;
        document.querySelectorAll('.article-row').forEach(function (row) {
            total += parseFloat(row.querySelector('.quantite-input').value) || 0;
        });
        const entier = Math.abs(total - Math.round(total)) < 0.001;
        document.getElementById('total-display').textContent = total.toLocaleString('fr-FR', {
            minimumFractionDigits: entier ? 0 : 2,
            maximumFractionDigits: entier ? 0 : 2
        });
        document.getElementById('articles-count').textContent = document.querySelectorAll('.article-row').length;
    }

    document.getElementById('add-article').addEventListener('click', function () {
        const container = document.getElementById('articles-container');
        const newArticle = document.querySelector('.article-row').cloneNode(true);
        newArticle.querySelectorAll('.select2-container').forEach(el => el.remove());
        newArticle.querySelectorAll('select').forEach(el => {
            el.style.display = '';
            el.removeAttribute('data-select2-id');
            el.selectedIndex = 0;
        });
        newArticle.removeAttribute('data-reserve');
        newArticle.removeAttribute('data-reserve-article');
        newArticle.querySelectorAll('input').forEach(input => {
            if (input.type !== 'hidden') input.value = '';
        });
        newArticle.querySelectorAll('[name]').forEach(field => {
            field.setAttribute('name', field.getAttribute('name').replace(/\[\d+\]/, '[' + articleIndex + ']'));
        });
        container.appendChild(newArticle);
        articleIndex++;
        initSelect2Article(newArticle.querySelector('.select2-article'));
        addArticleEvents(newArticle);
        updateTotal();
    });

    document.addEventListener('click', function (e) {
        if (!e.target.classList.contains('remove-article') && !e.target.closest('.remove-article')) return;
        if (document.querySelectorAll('.article-row').length <= 1) {
            alert('Le bon doit contenir au moins un article.');
            return;
        }
        const row = e.target.closest('.article-row');
        $(row).find('.select2-article').select2('destroy');
        row.remove();
        updateTotal();
    });

    $(document).ready(function () {
        initSelect2Client('.select2-client');
        document.querySelectorAll('.select2-article').forEach(initSelect2Article);
        document.querySelectorAll('.article-row').forEach(addArticleEvents);
        updateTotal();
    });
</script>
