<script src="{{ asset('vendor/namecard/qrcode.js') }}"></script>
<script src="{{ asset('vendor/namecard/render.js') }}"></script>
<script>
  const sample = @json($sample);
  document.querySelectorAll('[data-design]').forEach((n) => {
    const d = JSON.parse(n.dataset.design), svg = NameCard.render(d, 'front', sample, { labels: true });
    svg.classList.toggle('wide', d.w > d.h); n.append(svg);
  });
</script>