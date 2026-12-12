{{-- The solar essay's figures, calculator and the words around them, drawn by journal-solar.js in the page's language
     (its texts and model live there; the admin holds the essay's title, summary and card). --}}
<link rel="stylesheet" href="{{ asset('journal-solar.css') }}?v={{ filemtime(public_path('journal-solar.css')) }}">
<div class="sol" id="essay">
  <section class="wrap ja-text intro" id="intro"></section>

  <div class="minute">
    <div class="wide">
      <p class="k" data-t="minK"></p>
      <div class="tiles" id="tiles"></div>
    </div>
  </div>

  <section class="wrap ja-text" id="buy">
    <h2 class="ja-h" data-t="s0h"></h2>
    <p data-t="s0p"></p>
    <p data-t="s0p2"></p>
    <figure class="chart reveal">
      <p class="k" data-t="c0k"></p><h3 data-t="c0h"></h3>
      <div class="seg" id="buyHome"><button data-h="small" aria-pressed="false" data-t="hSmall"></button><button data-h="medium" aria-pressed="false" data-t="hMed"></button><button data-h="large" aria-pressed="true" data-t="hLarge"></button></div>
      <div class="seg" id="buySeg"><button data-b="1" aria-pressed="true" data-t="bYes"></button><button data-b="0" aria-pressed="false" data-t="bNo"></button></div>
      <div class="buy" id="buyList"></div>
      <figcaption data-t="capNote"></figcaption>
    </figure>
    <h3 class="sub" data-t="nbh"></h3>
    <p data-t="nbp"></p>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s1h"></h2>
    <p data-t="s1p"></p>
    <figure class="chart reveal" id="costFig">
      <p class="k" data-t="c1k"></p><h3 data-t="c1h"></h3>
      <div class="hbars" id="costBars"></div>
      <figcaption data-t="c1cap"></figcaption>
    </figure>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s2h"></h2>
    <p data-t="s2p"></p>
    <figure class="chart reveal">
      <p class="k" data-t="c2k"></p><h3 data-t="c2h"></h3>
      <div class="legend"><span><i style="background:var(--gold)"></i><span data-t="lgSun"></span></span><span><i style="background:var(--grey)"></i><span data-t="lgUse"></span></span></div>
      <div id="monthChart"></div>
      <figcaption data-t="c2cap"></figcaption>
    </figure>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s3h"></h2>
    <p data-t="s3p1"></p>
    <p data-t="s3p1b"></p>
    <p data-t="s3p1c"></p>
    <p data-t="s3p2"></p>
    <figure class="chart reveal">
      <p class="k" data-t="c3k"></p><h3 data-t="c3h"></h3>
      <div class="seg" id="srcSeg"><button data-s="both" aria-pressed="true" data-t="srcBoth"></button><button data-s="grid" aria-pressed="false" data-t="srcGrid"></button><button data-s="gen" aria-pressed="false" data-t="srcGen"></button></div>
      <div id="cumChart"></div>
      <div class="miles" id="miles"></div>
      <figcaption data-t="c3cap"></figcaption>
    </figure>
  </section>

  <section class="wide">
    <div class="wrap" style="padding:0">
      <h2 class="ja-h" data-t="s4h"></h2>
      <p data-t="s4p"></p>
    </div>
    <figure class="chart reveal">
      <p class="k" data-t="c4k"></p><h3 data-t="c4h"></h3>
      <div class="calc">
        <div class="controls">
          <form id="myForm" onsubmit="return false" novalidate>
          <label for="fRunaki" data-t="qRunaki"></label>
          <div class="money"><input id="fRunaki" inputmode="numeric" autocomplete="off"><span data-t="iqdMonth"></span></div>
          <label for="fGen" data-t="qGen"></label>
          <div class="money"><input id="fGen" inputmode="numeric" autocomplete="off"><span data-t="iqdMonth"></span></div>
          <p class="hint" data-t="genHint"></p>
          <label data-t="qPkg"></label>
          <div class="seg" id="pkgSeg"><button type="button" data-h="small" aria-pressed="false" data-t="hSmall"></button><button type="button" data-h="medium" aria-pressed="false" data-t="hMed"></button><button type="button" data-h="large" aria-pressed="true" data-t="hLarge"></button></div>
          <div class="seg" id="pkgBatt"><button type="button" data-b="1" aria-pressed="true" data-t="bYes"></button><button type="button" data-b="0" aria-pressed="false" data-t="bNo"></button></div>
          <div class="pair">
            <div><label for="fPanels" data-t="qPanels"></label><div class="step"><button type="button" data-f="fPanels" data-d="-1" aria-label="−">−</button><input id="fPanels" inputmode="numeric" autocomplete="off"><button type="button" data-f="fPanels" data-d="1" aria-label="+">+</button></div></div>
            <div><label for="fBatts" data-t="qBatts"></label><div class="step"><button type="button" data-f="fBatts" data-d="-1" aria-label="−">−</button><input id="fBatts" inputmode="numeric" autocomplete="off"><button type="button" data-f="fBatts" data-d="1" aria-label="+">+</button></div></div>
          </div>
          <p class="hint" id="sysHint"></p>
          </form>
          <label data-t="qPrice"></label>
          <div class="price" id="priceOut"></div>
          <input type="range" id="price" min="-40" max="20" step="5" value="0" aria-describedby="priceHint">
          <p id="priceHint" style="font-size:12.5px;color:var(--muted);line-height:1.6;margin-top:6px" data-t="priceHint"></p>
        </div>
        <div>
          <div class="out">
            <div><b id="oPay"></b><span data-t="oPay"></span></div>
            <div><b id="oSave"></b><span data-t="oSave"></span></div>
            <div><b id="o25"></b><span data-t="o25"></span></div>
          </div>
          <p class="mine" id="myBills"></p>
          <div id="calcChart"></div>
          <div class="miles" id="calcMiles"></div>
        </div>
      </div>
      <figcaption data-t="c4cap"></figcaption>
    </figure>
    <div class="wrap" style="padding:0;margin-top:28px"><p class="honest" data-t="honest" style="border-inline-start:3px solid var(--gold);padding-inline-start:18px"></p></div>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s5h"></h2>
    <p data-t="s5p"></p>
    <figure class="chart reveal">
      <p class="k" data-t="c5k"></p><h3 data-t="c5h"></h3>
      <div class="legend"><span><i style="background:var(--grey)"></i><span data-t="lgBefore"></span></span><span><i style="background:var(--gold)"></i><span data-t="lgAfter"></span></span></div>
      <div id="billChart"></div>
      <figcaption data-t="c5cap"></figcaption>
    </figure>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s6h"></h2>
    <ol class="four" id="four"></ol>
  </section>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="s7h"></h2>
    <ul class="check" id="check"></ul>
  </section>

  <div class="appeal">
    <div class="wrap">
      <p class="k" data-t="apK"></p>
      <h2 class="ja-h" data-t="apH" style="margin-top:12px"></h2>
      <p data-t="apP"></p>
      <blockquote><p data-t="quote"></p><cite data-t="cite"></cite></blockquote>
    </div>
  </div>

  <section class="wrap ja-text">
    <h2 class="ja-h" data-t="asH"></h2>
    <div class="assume"><ul id="assume"></ul></div>
    <h2 class="ja-h" data-t="srH"></h2>
    <ol class="sources">
      <li><a href="https://runaki.gov.krd/en/calculator/">Runaki — residential tariff calculator (KRG, May 2025 tariffs)</a></li>
      <li><a href="https://www.hawlergov.org/app/ku/node/3575">Erbil Governorate — private generator prices, October 2025</a></li>
      <li><a href="https://www.giz.de/en/downloads/giz2025-en-Green-Lending-in-the-Kurdistan-Region-of-Iraq.pdf">GIZ (2025) — Green Lending in the Kurdistan Region of Iraq: PV prices, quotes, generator spending, CBI loans</a></li>
      <li><a href="https://enlilcenter.org/articles/iraq-rooftop-solar-zero-duty-net-metering">Enlil Center (Oct 2026) — Zero duty, no rules yet: Iraq's rooftop solar opening (PVGIS yields, cost per kWh, net metering status)</a></li>
      <li><a href="https://theamargi.com/posts/kurdistan-turns-to-renewable-energy">The Amargi (Mar 2026) — Kurdistan turns to renewable energy (110 MW, prices, 3,000 MW target)</a></li>
      <li><a href="https://www.juancole.com/2025/10/kurdistan-gigawatts-households.html">Juan Cole (Oct 2025) — Sulaimani households and the 3 GW goal</a></li>
      <li><a href="https://www.rudaw.net/english/kurdistan/150220242">Rudaw (Feb 2024) — Erbil's shift to solar</a></li>
      <li><a href="https://profilesolar.com/locations/Iraq/Erbil/">Profile Solar — Erbil seasonal output and best tilt (NASA POWER)</a></li>
      <li><a href="https://www.rudaw.net/english/kurdistan/02082025">Rudaw (Aug 2025) — Erbil air cleaner as private generators phase out</a></li>
    </ol>
  </section>
</div>
<script src="{{ asset('journal-solar.js') }}?v={{ filemtime(public_path('journal-solar.js')) }}" defer></script>
