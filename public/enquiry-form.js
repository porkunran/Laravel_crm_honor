// Puts the CRM's enquiry form where this script tag stands. Set up under Integrations in the CRM.
(() => {
    const tag = document.currentScript;
    if (!tag) return;

    const origin = new URL(tag.src).origin;
    const form = new URL('/enquiry-form', origin);
    const extra = {
        form: tag.dataset.form,
        project: tag.dataset.project,
        theme: tag.dataset.theme,
        // Without the query: it can hold things about the visitor that we don't need.
        page: location.origin + location.pathname,
        campaign: new URLSearchParams(location.search).get('utm_campaign'),
    };
    Object.entries(extra).forEach(([name, value]) => value && form.searchParams.set(name, value));

    const frame = document.createElement('iframe');
    frame.src = form.href;
    frame.title = 'Enquiry form';
    frame.style.cssText = 'display:block;width:100%;height:680px;border:0;color-scheme:normal';
    tag.after(frame);

    window.addEventListener('message', (event) => {
        const height = event.data?.enquiryForm;
        if (event.origin === origin && event.source === frame.contentWindow && Number.isFinite(height)) frame.style.height = `${Math.min(Math.ceil(height), 3000)}px`;
    });
})();
