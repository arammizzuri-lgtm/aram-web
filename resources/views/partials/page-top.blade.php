{{-- The bar across the top of the standalone pages (a project, every project,
     careers, the estimator, the saved list, the heritage pages…): the
     studio's name home, the visitor's saved projects once there are any
     (saved.js), Contact, the three languages and the Index button, which
     opens the whole site as a sheet index (partials/site-index) — the same
     as the homepage's. The bar steps out of the way while the visitor reads
     down the page and comes back when they scroll up (site-index.js).
     $otherUrl: this page in the other language (older pages still pass it;
     the languages come from site_lang_urls now). $langUrls: where the
     language links lead instead of this page in each language ([code =>
     url]) — a page not found sends them home, not to the same missing page
     again. $markHere: false where the index should not say which page this
     is (a page not found). The bar itself is partials/brand-top. --}}
@include('partials.brand-theme')
@include('partials.brand-top', ['bnSolid' => true, 'langUrls' => $langUrls ?? null, 'markHere' => $markHere ?? true])
