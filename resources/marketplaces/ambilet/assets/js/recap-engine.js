/* Recap-ul anului pe AmBilet: motorul celor patru modele de story (generat din artefactul aprobat 03.12.2026).
   AmbRecap.mount(el, model, data, {loop}) → player cu play()/stop(). Datele vin din /customer/recap sau /recap/{cod}. */
(function(){
  'use strict';

  'use strict';
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const RO_D='M199.8 55.4L202.6 54.0L203.1 49.5L208.8 51.7L212.8 49.3L215.3 42.9L218.1 40.2L224.6 42.1L233.3 50.7L235.8 50.7L240.3 52.9L241.8 52.9L244.1 50.2L247.6 49.5L256.1 51.3L262.6 51.2L267.3 55.1L267.8 56.6L276.3 53.7L278.6 53.9L284.3 56.2L287.1 58.6L292.3 60.3L298.6 58.1L302.1 57.9L306.3 54.7L315.6 55.6L321.9 59.1L325.1 66.0L334.1 70.4L340.1 79.0L348.6 77.5L352.9 75.7L355.9 73.0L362.6 62.2L365.6 60.1L399.6 56.6L409.9 53.4L425.6 52.2L428.9 50.7L435.6 40.7L437.9 28.7L439.6 29.2L444.4 27.4L457.6 25.0L464.6 22.5L466.9 24.0L467.6 23.0L468.4 24.5L473.9 24.7L479.2 29.1L479.9 31.6L481.9 29.6L482.9 30.2L483.7 32.4L486.2 33.3L485.4 35.0L483.9 35.0L483.9 35.6L487.2 37.2L487.9 36.5L489.7 37.8L488.7 39.9L489.2 42.2L490.4 44.3L493.9 46.6L493.9 47.5L492.4 48.0L492.7 49.2L494.7 48.6L496.2 51.3L497.2 50.8L497.9 51.7L498.2 52.7L496.7 54.2L498.7 56.2L497.4 57.8L500.9 61.0L500.9 65.2L503.9 67.2L501.4 68.6L506.2 74.8L506.7 78.2L505.2 78.5L507.4 83.4L511.9 89.2L516.2 92.2L516.9 96.3L518.2 96.6L519.2 100.8L524.4 102.5L526.7 104.9L525.4 108.4L526.7 109.4L525.9 112.5L527.9 114.0L530.4 119.4L537.2 122.4L538.7 124.8L538.4 126.1L540.9 129.5L542.4 133.7L541.4 134.4L542.2 135.6L545.2 137.1L544.9 138.6L551.4 143.9L551.4 145.4L556.4 147.4L557.7 146.8L561.4 152.8L562.9 156.5L562.4 159.8L563.7 160.6L564.4 163.8L564.2 166.5L571.9 183.7L572.9 189.3L571.7 191.7L570.9 199.6L572.7 202.3L572.9 207.2L571.4 208.4L571.9 209.9L570.4 211.1L570.2 214.1L568.7 215.6L569.2 218.9L568.2 221.2L565.2 223.1L564.9 225.9L563.2 226.6L565.7 231.7L561.9 242.7L562.4 244.0L561.4 248.6L564.4 258.2L563.9 260.6L564.9 262.9L563.4 264.6L563.7 267.5L566.4 273.9L567.4 286.7L563.2 287.6L559.9 290.6L565.4 294.0L567.2 296.9L567.2 300.6L570.4 305.0L572.2 304.8L575.7 307.8L575.2 309.9L578.7 317.6L595.7 325.2L604.9 327.3L610.7 326.6L611.4 325.6L609.4 324.7L608.4 322.5L610.7 320.8L610.7 317.8L613.4 317.8L620.4 322.0L621.9 321.5L623.4 317.6L625.4 317.5L630.0 313.9L637.7 310.9L641.0 307.7L644.7 307.8L647.5 305.6L655.2 307.0L664.7 310.5L670.5 315.4L672.0 322.7L671.0 325.6L671.5 326.9L671.0 328.4L668.5 328.3L668.5 328.9L671.5 333.5L673.7 333.8L671.5 338.2L670.5 348.9L668.5 357.1L669.0 359.2L667.2 362.0L668.2 363.9L667.7 365.1L665.7 365.9L664.2 368.0L663.0 367.3L636.0 371.5L628.9 376.6L625.2 381.1L623.4 375.6L632.0 372.5L634.7 369.6L635.2 367.3L632.0 362.6L632.5 365.9L629.5 366.8L628.4 365.3L628.7 355.5L632.0 354.3L633.0 352.9L628.4 349.5L623.2 348.9L622.4 351.2L619.4 352.1L616.9 354.4L615.7 357.8L616.7 359.5L615.7 360.9L616.4 362.6L621.9 367.3L619.9 368.6L620.9 369.3L619.9 371.7L621.4 373.5L616.7 374.4L611.9 377.2L610.4 379.4L610.9 381.3L611.9 380.3L611.7 381.6L610.2 382.0L610.7 385.5L616.2 383.8L619.2 380.3L618.2 378.3L623.9 380.8L624.4 382.5L622.4 386.0L620.9 386.5L623.4 381.3L621.9 380.3L622.2 382.1L619.4 381.8L618.9 382.5L614.9 386.5L609.4 389.9L610.9 386.5L608.4 387.4L608.4 389.6L610.4 391.4L606.7 393.3L606.7 394.8L607.7 393.5L609.4 394.8L607.4 401.4L607.9 403.4L609.4 401.6L609.7 399.2L615.2 393.3L618.7 391.3L619.9 387.9L619.4 389.9L614.4 400.7L611.2 403.2L604.7 411.9L603.9 415.4L602.9 414.7L600.2 417.1L599.4 423.5L602.4 433.1L600.7 432.8L599.4 434.5L602.4 450.2L597.9 462.5L595.9 475.9L585.9 476.5L571.2 473.8L556.7 467.1L554.4 465.0L549.7 450.7L545.7 451.2L540.9 453.9L536.4 455.1L531.9 447.7L530.2 447.0L526.2 448.3L512.9 448.5L510.9 445.5L504.7 441.1L504.9 438.7L503.7 437.7L493.2 435.5L488.2 432.3L486.4 433.5L478.2 434.3L469.1 439.2L438.4 444.8L427.4 448.8L422.4 453.1L420.6 456.6L412.1 463.0L401.6 476.9L398.6 478.0L393.9 478.2L390.1 481.3L385.9 482.9L380.9 482.9L375.4 485.0L372.4 484.6L364.9 479.6L353.1 478.0L344.9 475.0L330.1 476.2L310.3 469.8L302.8 474.0L288.8 474.7L264.1 468.1L258.6 465.4L252.6 466.7L249.6 466.2L242.1 462.0L231.1 461.3L224.6 462.3L217.6 465.2L202.8 466.6L200.6 466.1L198.1 462.5L200.6 450.5L210.1 446.8L211.1 443.8L210.6 440.7L201.8 437.7L186.8 427.1L186.3 419.5L182.1 418.4L177.1 415.1L174.1 409.7L173.8 405.8L172.1 403.6L172.6 400.0L177.1 398.9L179.3 393.5L182.1 393.1L187.6 395.8L190.6 394.8L192.1 391.8L187.6 386.9L182.1 386.2L179.8 385.0L172.6 377.6L168.6 376.6L165.3 379.9L160.1 382.3L151.8 398.5L150.8 399.5L147.8 399.7L145.0 397.8L144.3 395.0L142.0 393.1L138.5 384.2L128.8 380.1L122.0 382.3L115.0 381.3L112.5 378.6L110.8 373.4L109.5 372.2L97.0 371.0L95.8 368.3L93.3 366.8L95.0 363.6L103.0 362.7L106.8 361.0L107.0 359.2L105.3 356.6L97.8 354.1L96.3 353.1L96.0 351.4L94.0 351.1L93.8 350.2L95.3 348.0L98.8 346.8L100.3 340.8L103.8 338.1L103.8 335.5L97.5 330.0L86.0 327.1L79.3 319.7L75.8 321.2L74.0 319.3L68.3 316.8L56.8 303.8L53.3 302.1L52.8 300.7L55.5 298.4L52.5 289.4L54.3 282.8L54.0 273.7L52.3 273.6L50.5 276.4L47.8 275.8L44.8 271.2L44.3 267.3L42.0 265.5L39.8 261.2L37.3 259.5L33.5 258.7L24.5 252.3L21.3 244.7L16.8 239.1L19.8 235.6L30.8 235.2L32.5 232.5L38.0 234.4L41.8 237.1L46.0 236.2L48.5 234.4L49.3 231.2L51.8 230.8L51.3 226.3L55.5 223.2L58.3 222.9L60.8 224.6L63.0 223.7L66.8 225.1L69.5 224.8L71.8 226.8L73.0 226.5L76.3 222.4L79.5 221.6L81.8 211.6L83.0 210.2L87.3 209.6L89.0 208.4L86.5 202.3L87.5 198.6L89.8 195.4L90.3 189.6L91.5 188.3L97.0 187.4L99.8 182.5L101.8 182.4L104.3 179.7L104.5 177.7L102.0 175.6L102.3 174.4L105.3 167.9L110.0 165.2L110.3 159.4L114.5 155.7L116.0 150.6L113.5 147.8L116.0 144.6L122.5 139.5L123.5 135.9L126.5 132.7L127.0 127.3L129.3 120.2L133.3 115.0L137.5 113.3L139.0 110.6L138.0 100.7L139.5 98.3L145.8 92.9L150.3 91.4L153.3 82.6L157.8 77.7L161.3 76.3L166.6 76.5L168.3 71.8L170.6 71.3L175.6 74.0L178.1 74.3L183.3 72.8L187.8 68.2L190.8 67.6L191.8 66.0L191.3 63.8L192.1 62.5L197.1 59.8L199.8 55.4Z', MD_D='M459.6 24.2L460.1 21.6L463.4 19.1L463.9 16.9L465.4 17.4L467.9 20.8L470.6 21.3L471.6 19.3L470.9 13.4L471.6 12.3L473.7 12.8L474.7 10.8L477.7 11.7L482.4 14.9L485.7 13.7L488.7 14.0L487.9 11.0L488.9 10.0L498.4 13.9L500.7 13.9L503.4 12.7L507.4 7.6L509.9 6.4L514.4 8.8L519.7 4.9L521.2 2.7L528.2 1.5L528.4 4.2L529.9 4.9L538.4 4.7L540.9 5.9L546.4 10.1L550.7 16.1L560.9 18.6L562.7 21.6L561.2 25.5L562.2 26.2L564.9 26.0L568.2 24.2L568.9 27.7L570.7 29.2L576.2 26.4L580.7 26.2L581.4 28.9L580.9 30.9L578.2 33.6L577.7 36.5L578.4 37.3L579.9 37.0L582.7 33.1L584.4 32.9L586.2 35.0L584.9 37.8L586.7 41.7L588.9 43.6L589.7 43.4L591.7 35.1L595.7 34.5L601.9 37.0L609.2 37.5L611.2 38.8L613.4 47.5L616.9 52.4L621.7 56.6L623.9 57.4L626.4 56.9L629.5 53.0L631.7 52.0L634.7 53.2L637.2 61.0L641.7 63.0L637.5 69.9L637.5 71.1L640.7 72.5L641.7 74.5L639.0 78.2L638.0 88.7L633.5 96.6L636.0 105.0L638.0 107.1L639.2 105.4L641.5 105.4L644.7 108.9L646.2 112.1L650.2 114.7L650.7 119.2L653.7 122.1L657.2 120.6L658.7 116.2L661.5 116.2L664.0 117.5L665.5 124.0L663.0 126.7L663.0 136.4L662.0 137.6L658.5 138.5L661.2 144.0L663.5 141.0L664.7 140.8L667.0 143.9L666.5 146.8L665.0 148.8L664.0 155.4L664.7 156.5L667.5 156.9L669.0 158.6L673.5 159.6L677.5 164.1L683.7 164.6L686.2 166.8L687.0 169.2L689.7 169.0L691.5 177.5L690.0 186.8L691.2 192.2L690.5 194.2L687.7 194.7L688.0 196.9L692.7 200.8L695.0 200.6L696.2 203.0L695.7 203.8L700.0 207.7L701.7 206.9L703.7 207.7L700.2 212.6L689.0 212.6L682.7 216.0L681.2 214.5L681.2 211.1L679.5 207.9L674.7 202.8L674.0 207.2L670.7 207.7L670.0 212.4L668.0 213.8L665.7 213.1L662.7 208.7L658.7 207.5L658.0 206.0L659.2 203.0L658.7 201.8L657.0 201.5L655.5 202.3L651.2 208.4L646.5 202.8L645.2 204.8L645.5 209.1L644.5 210.4L643.2 210.6L639.2 214.3L638.0 213.3L639.7 208.2L639.2 197.6L638.0 196.2L636.5 196.2L621.4 204.5L619.9 206.7L619.7 209.6L621.4 218.0L620.4 222.7L621.7 225.8L625.9 229.5L626.2 231.7L620.9 241.1L622.2 249.9L607.2 254.7L606.4 256.2L607.7 262.9L606.9 266.3L602.2 268.8L602.2 272.2L600.4 273.4L595.7 273.7L594.7 275.8L595.2 277.6L591.4 279.8L588.7 284.2L591.2 286.6L592.9 292.0L590.7 293.3L590.7 299.1L584.7 299.6L574.4 297.9L570.9 300.7L569.7 303.8L567.2 300.6L567.2 296.9L565.4 294.0L559.9 290.6L563.2 287.6L567.4 286.7L566.4 273.9L563.7 267.5L563.4 264.6L564.9 262.9L563.9 260.6L564.4 258.2L561.4 248.6L562.4 244.0L561.9 242.7L565.7 231.7L563.2 226.6L564.9 225.9L565.2 223.1L568.2 221.2L569.2 218.9L568.7 215.6L570.2 214.1L570.4 211.1L571.9 209.9L571.4 208.4L572.9 207.2L572.7 202.3L570.9 199.6L571.7 191.7L572.9 189.3L572.7 186.4L568.2 176.0L568.2 174.1L564.2 166.5L563.7 160.6L562.4 159.8L562.9 156.5L557.7 146.8L556.4 147.4L551.4 145.4L551.4 143.9L544.9 138.6L545.2 137.1L542.2 135.6L541.4 134.4L542.4 133.7L540.9 129.5L538.4 126.1L538.7 124.8L537.2 122.4L530.4 119.4L527.9 114.0L525.9 112.5L526.7 109.4L525.4 108.4L526.7 104.9L526.2 104.0L524.4 102.5L519.2 100.8L518.2 96.6L516.9 96.3L516.2 92.2L511.9 89.2L507.4 83.4L505.2 78.5L506.7 78.2L506.2 74.8L501.4 68.6L503.9 67.2L500.9 65.2L500.9 61.0L497.4 57.8L498.7 56.2L496.7 54.2L498.2 52.7L497.9 51.7L497.2 50.8L496.2 51.3L494.7 48.6L492.7 49.2L492.4 48.0L493.9 47.5L493.9 46.6L490.4 44.3L489.2 42.2L488.7 39.9L489.7 37.8L487.9 36.5L487.2 37.2L483.9 35.6L483.9 35.0L485.4 35.0L486.2 33.3L483.7 32.4L481.9 29.6L479.9 31.6L479.2 29.1L472.7 24.2L468.4 24.5L467.6 23.0L466.9 24.0L464.6 22.5L459.6 24.2Z', LOGO_C='/assets/brand/ambilet-logo.svg', LOGO_W='/assets/brand/ambilet-logo-alb.svg';
  const roXY=(lat,lng)=>[(lng-20)*69.466,(48.5-lat)*100];
  const bXY=(lat,lng)=>[50+(lng-26.1025)*265,50-(lat-44.4268)*370];
  const fmt=n=>n.toLocaleString('ro-RO');
  const STAR='<svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>';

  const pl=(n,one,many)=> n===1 ? one : `${n}${n>=20&&(n%100===0||n%100>=20)?' de':''} ${many}`;
  let D=null;
  /* ---------- harta ---------- */
  function curve(pts,bend){ let d=`M${pts[0][0].toFixed(1)} ${pts[0][1].toFixed(1)}`; for(let k=1;k<pts.length;k++){ const a=pts[k-1],b=pts[k]; d+=` Q${((a[0]+b[0])/2+(b[1]-a[1])*bend).toFixed(1)} ${((a[1]+b[1])/2-(b[0]-a[0])*bend).toFixed(1)} ${b[0].toFixed(1)} ${b[1].toFixed(1)}`; } return d; }
  function svgRO(){
    const pts=D.stops.map(s=>roXY(s[1],s[2])), d=curve(pts,.18);
    const line=a=>a.map(p=>roXY(p[0],p[1]).map(v=>v.toFixed(1)).join(' ')).join(' L');
    const ref=[['Timișoara',45.7489,21.2087],['Oradea',47.0465,21.9189],['Constanța',44.1598,28.6348],['Craiova',44.3302,23.7949],['Brașov',45.6427,25.5887],['Sibiu',45.7983,24.1256],['Galați',45.4353,28.008],['Suceava',47.6514,26.2556]].filter(r=>!D.cities.includes(r[0]));
    const uniq=[...new Map(D.stops.map(s=>[s[0],s])).values()];
    const pins=uniq.map((s,k)=>{ const [x,y]=roXY(s[1],s[2]); const right=x<470; return `<g class="pin" style="transform-origin:${x}px ${y}px"><circle class="halo" cx="${x}" cy="${y}" r="17"/><circle class="dotp" cx="${x}" cy="${y}" r="6.5"/><text class="pinlb" x="${x+(right?13:-13)}" y="${y-13}" text-anchor="${right?'start':'end'}" font-size="24" style="stroke-width:5px">${s[0]}</text></g>`; }).join('');
    return `<svg viewBox="0 0 720 500" aria-hidden="true">
      <path class="neigh" d="${MD_D}"/>
      <path class="land draw" d="${RO_D}"/>
      <path class="relief" d="M${line([[47.9,24.6],[47.2,25.6],[46.3,26.05],[45.7,26.4],[45.45,25.6],[45.4,24.5],[45.35,23.2],[45.1,22.25],[44.8,22.45]])}" stroke-width="26"/>
      <path class="relief" d="M${line([[47.0,22.9],[46.6,22.75],[46.3,22.9],[46.15,23.3]])}" stroke-width="18"/>
      <text x="690" y="470" fill="rgba(147,197,253,.4)" font-size="15" font-style="italic" font-weight="700" text-anchor="end" font-family="Plus Jakarta Sans,sans-serif">Marea Neagră</text>
      <g class="refc">${ref.map(r=>{ const [x,y]=roXY(r[1],r[2]); return `<circle cx="${x}" cy="${y}" r="3.5"/><text x="${x+7}" y="${y+5}">${r[0]}</text>`; }).join('')}</g>
      <path class="trail" d="${d}" stroke-width="7"/><path class="route" data-rt d="${d}" stroke-width="4"/>
      ${pins}<circle class="car" data-car r="7.5" cx="${pts[0][0]}" cy="${pts[0][1]}"/></svg>`;
  }
  function svgBuc(){
    const P=(la,ln)=>bXY(la,ln).map(v=>v.toFixed(1)).join(' ');
    const city=[[44.53,26.085],[44.50,26.17],[44.445,26.225],[44.385,26.20],[44.335,26.12],[44.37,26.03],[44.43,25.97],[44.49,26.02]].map(p=>bXY(p[0],p[1]));
    let cd=`M${city[0][0].toFixed(1)} ${city[0][1].toFixed(1)}`; for(let k=1;k<=city.length;k++){ const a=city[k-1],b=city[k%city.length]; cd+=` Q${((a[0]+b[0])/2+(b[1]-a[1])*.12).toFixed(1)} ${((a[1]+b[1])/2-(b[0]-a[0])*.12).toFixed(1)} ${b[0].toFixed(1)} ${b[1].toFixed(1)}`; }
    const riv=`M${P(44.452,26.035)} Q${P(44.448,26.045)} ${P(44.442,26.06)} T${P(44.4268,26.1025)} T${P(44.41,26.15)} T${P(44.392,26.205)} T${P(44.389,26.235)}`;
    const lakes=[[44.475,26.083,4.2,2.2,-20],[44.468,26.105,3.2,1.4,-10],[44.462,26.125,3,1.3,10],[44.452,26.16,4.2,1.6,20],[44.452,26.035,4.4,2.6,0]].map(l=>{ const [x,y]=bXY(l[0],l[1]); return `<ellipse class="water" cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" rx="${l[2]}" ry="${l[3]}" transform="rotate(${l[4]} ${x.toFixed(1)} ${y.toFixed(1)})"/>`; }).join('');
    const rad=a=>(a-90)*Math.PI/180;
    const sec=[315,20,100,175,215,265].map(a=>`<line class="secln" x1="50" y1="50" x2="${(50+42*Math.cos(rad(a))).toFixed(1)}" y2="${(50+42*Math.sin(rad(a))).toFixed(1)}" stroke-width=".4"/>`).join('');
    const secl=[[347,'Sector 1'],[60,'Sector 2'],[137,'Sector 3'],[195,'Sector 4'],[240,'Sector 5'],[290,'Sector 6']].map(([a,t])=>`<text class="seclb" x="${(50+30*Math.cos(rad(a))).toFixed(1)}" y="${(50+30*Math.sin(rad(a))).toFixed(1)}" text-anchor="middle">${t}</text>`).join('');
    const pts=D.stops.map(s=>bXY(s[1],s[2])), d=curve(pts,.25);
    const pins=D.places.map(s=>{ const [x,y]=bXY(s[1],s[2]); const right=x<47; return `<g class="pin" style="transform-origin:${x}px ${y}px"><circle class="halo" cx="${x}" cy="${y}" r="2.6"/><circle class="dotp" cx="${x}" cy="${y}" r="1.1"/><text class="pinlb" x="${x+(right?-2.6:2.6)}" y="${y-2.2}" text-anchor="${right?'end':'start'}" font-size="3.3" style="stroke-width:.8px">${s[0]}</text></g>`; }).join('');
    return `<svg viewBox="0 0 100 100" aria-hidden="true">
      <path class="cityg land draw" d="${cd} Z" style="stroke-width:.6"/>
      <circle class="ring" cx="50" cy="50" r="6" stroke-width=".5"/><circle class="ring" cx="50" cy="50" r="11.5" stroke-width=".5"/><circle class="ring" cx="50" cy="50" r="20" stroke-width=".4" stroke-dasharray="1 1.5"/>
      ${sec}${secl}<path class="riv" d="${riv}" stroke-width="1.1"/>${lakes}
      <text x="70" y="64" fill="rgba(147,197,253,.6)" font-size="2.6" font-weight="700" font-style="italic" font-family="Plus Jakarta Sans,sans-serif" transform="rotate(14 70 64)">Dâmbovița</text>
      <text x="44" y="28" fill="rgba(147,197,253,.55)" font-size="2.2" font-weight="700" font-style="italic" font-family="Plus Jakarta Sans,sans-serif">Herăstrău</text>
      <path class="trail" d="${d}" stroke-width="1.6"/><path class="route" data-rt d="${d}" stroke-width=".9"/>
      ${pins}<circle class="car" data-car r="1.3" cx="${pts[0][0]}" cy="${pts[0][1]}"/></svg>`;
  }
  function runMap(s){
    const rt=s.querySelector('[data-rt]'), car=s.querySelector('[data-car]'), km=s.querySelector('[data-km]'), pins=[...s.querySelectorAll('.pin')];
    const L=rt.getTotalLength(); rt.style.strokeDasharray=L; rt.style.strokeDashoffset=L; pins.forEach(p=>p.classList.remove('in'));
    pins.forEach((p,k)=>setTimeout(()=>p.classList.add('in'), reduce?0:1100+k*260));
    const t0=performance.now()+(reduce?0:1100+pins.length*260), dur=reduce?1:2800;
    (function f(n){ if(!s.classList.contains('on')) return; const k=Math.max(0,Math.min(1,(n-t0)/dur)), e=1-Math.pow(1-k,2);
      rt.style.strokeDashoffset=L*(1-e); const pt=rt.getPointAtLength(L*e); car.setAttribute('cx',pt.x); car.setAttribute('cy',pt.y); if(km) km.textContent=fmt(Math.round(D.km*e)); if(k<1) requestAnimationFrame(f); })(performance.now());
  }
  function countUp(node,to,ms,delay){ setTimeout(()=>{ const t0=performance.now(); (function f(n){ const k=reduce?1:Math.min(1,(n-t0)/ms); node.textContent=fmt(Math.round(to*(1-Math.pow(1-k,3)))); if(k<1) requestAnimationFrame(f); })(t0); },reduce?0:delay||0); }


  function svgCity(){
    const W=(la,ln,z)=>{ const n=256*Math.pow(2,z), s=Math.sin(la*Math.PI/180); return [(ln+180)/360*n, (.5-Math.log((1+s)/(1-s))/(4*Math.PI))*n]; };
    const pl2=D.places.length?D.places:D.stops;
    let z=15; for(; z>11; z--){ const ps=pl2.map(p=>W(p[1],p[2],z)); const xs=ps.map(p=>p[0]), ys=ps.map(p=>p[1]); if(Math.max(...xs)-Math.min(...xs)<300 && Math.max(...ys)-Math.min(...ys)<300) break; }
    const ps=pl2.map(p=>W(p[1],p[2],z)); const cx=(Math.min(...ps.map(p=>p[0]))+Math.max(...ps.map(p=>p[0])))/2, cy=(Math.min(...ps.map(p=>p[1]))+Math.max(...ps.map(p=>p[1])))/2;
    const V=(la,ln)=>{ const [x,y]=W(la,ln,z); return [50+(x-cx)/5.12, 50+(y-cy)/5.12]; };
    const key=(window.AMBILET&&window.AMBILET.cartoKey)||window.AMBILET_CARTO||'';
    const tiles=[]; const t0x=Math.floor((cx-640)/256), t1x=Math.floor((cx+640)/256), t0y=Math.floor((cy-300)/256), t1y=Math.floor((cy+300)/256), max=Math.pow(2,z);
    for(let ty=t0y; ty<=t1y; ty++) for(let tx=t0x; tx<=t1x; tx++){ if(ty<0||ty>=max) continue; const wx=((tx%max)+max)%max;
      const osm=`https://tile.openstreetmap.org/${z}/${wx}/${ty}.png`;
      tiles.push(`<img alt="" loading="eager" decoding="async" src="https://basemaps.cartocdn.com/dark_all/${z}/${wx}/${ty}@2x.png${key?'?key='+encodeURIComponent(key):''}" onerror="this.onerror=null;this.className='osm';this.src='${osm}'" style="left:${((tx*256-(cx-256))/5.12).toFixed(3)}%;top:${((ty*256-(cy-256))/5.12).toFixed(3)}%">`); }
    const pts=D.stops.map(s=>V(s[1],s[2])), d=curve(pts,.25);
    const pins=pl2.map(s=>{ const [x,y]=V(s[1],s[2]); const right=x>62; return `<g class="pin" style="transform-origin:${x}px ${y}px"><circle class="halo" cx="${x}" cy="${y}" r="2.6"/><circle class="dotp" cx="${x}" cy="${y}" r="1.1"/><text class="pinlb" x="${x+(right?-3:3)}" y="${y-2.4}" text-anchor="${right?'end':'start'}" font-size="3.3" style="stroke-width:.8px">${s[0]}</text></g>`; }).join('');
    return `<div class="cmap" aria-hidden="true"><div class="cmap__sq">${tiles.join('')}</div><span class="cmap__city">${D.city||''}</span><span class="cmap__att">© OpenStreetMap © CARTO</span></div>
      <svg viewBox="0 0 100 100" aria-hidden="true"><circle class="ring" cx="${pts[0]?pts[0][0]:50}" cy="${pts[0]?pts[0][1]:50}" r="8" stroke-width=".4" stroke-dasharray="1 1.5"/>
      <path class="trail" d="${d}" stroke-width="1.6"/><path class="route" data-rt d="${d}" stroke-width=".9"/>
      ${pins}<circle class="car" data-car r="1.3" cx="${pts[0]?pts[0][0]:50}" cy="${pts[0]?pts[0][1]:50}"/></svg>`;
  }

  /* ---------- player (fără interfața Instagram; o bară de progres a noastră) ---------- */
  // cuvintele cu cratimă („într-o”, „ți-am”) nu se despart pe două rânduri
  function nbh(root){ const w=document.createTreeWalker(root,NodeFilter.SHOW_TEXT), list=[]; const re=/[\p{L}\d]-[\p{L}\d]/u;
    while(w.nextNode()){ const n=w.currentNode; if(re.test(n.nodeValue) && !(n.parentNode.closest&&n.parentNode.closest('svg'))) list.push(n); }
    list.forEach(n=>{ const f=document.createDocumentFragment(); n.nodeValue.split(/(\S*[\p{L}\d]-[\p{L}\d]\S*)/u).forEach((part,i)=>{ if(!part) return; if(i%2){ const s=document.createElement('span'); s.style.whiteSpace='nowrap'; s.textContent=part; f.appendChild(s); } else f.appendChild(document.createTextNode(part)); }); n.parentNode.replaceChild(f,n); }); }
  function Player(el,build,cls){
    const p={i:0,t0:0,paused:true,el2:0,raf:0};
    function mount(){ p.slides=build(); p.total=p.slides.reduce((a,x)=>a+x.dur,0); el.innerHTML=`<div class="st ${cls}">${p.slides.map(s=>`<div class="slide ${s.cls||''}">${s.html}</div>`).join('')}<div class="grain"></div><div class="pbar"><i></i></div></div>`;
      nbh(el); p.els=[...el.querySelectorAll('.slide')]; p.bar=el.querySelector('.pbar i'); show(0); }
    function show(k){ p.i=k; p.t0=performance.now(); p.els.forEach((s,j)=>s.classList.toggle('on',j===k)); p.before=p.slides.slice(0,k).reduce((a,x)=>a+x.dur,0);
      const s=p.els[k]; s.classList.remove('on'); void s.offsetWidth; s.classList.add('on'); p.slides[k].enter&&p.slides[k].enter(s); }
    function tick(n){ if(!p.paused){ const e2=Math.min(p.slides[p.i].dur,n-p.t0); if(p.bar) p.bar.style.width=((p.before+e2)/p.total*100)+'%';
        if(e2>=p.slides[p.i].dur){ if(p.i+1<p.slides.length||p.loop) show((p.i+1)%p.slides.length); else { p.paused=true; p.onEnd&&p.onEnd(); } } }
      p.raf=requestAnimationFrame(tick); }
    el.addEventListener('click',()=>{ if(p.paused) return; show((p.i+1)%p.slides.length); });
    p.play=()=>{ p.paused=false; show(0); };
    p.stop=()=>{ p.paused=true; cancelAnimationFrame(p.raf); if(p_iv) clearInterval(p_iv); };
    mount(); p.raf=requestAnimationFrame(tick); return p;
  }
  /* ---------- Model A ---------- */
  const MONTHS=['ianuarie','februarie','martie','aprilie','mai','iunie','iulie','august','septembrie','octombrie','noiembrie','decembrie'];
  function buildA(){
    const name=D.name.toUpperCase();
    const marq=(t,cls,top)=>`<div class="marq ${cls}" style="top:${top}cqw"><span>${t}</span><span>${t}</span></div>`;
    const stubCls=['s-red','s-wht','s-acc','s-ink'];
    const n=D.stubs.length, cols=2;
    const few=n<=3, boardH=few?18+n*20:84;
    const stubs=D.stubs.map((s,k)=>{ if(few) return `<div class="stub big ${stubCls[(k*3)%4]}" style="left:18cqw;top:${6+k*20}cqw;--r:${k%2?3:-3}deg;z-index:${k}"><i></i><b>${s[0]}</b><small>${s[1]}</small></div>`;
      const c=k%cols, r=Math.floor(k/cols), rows=Math.ceil(n/cols); const gap=(84-14)/Math.max(1,rows-1); return `<div class="stub ${stubCls[(k*3)%4]}" style="left:${4+c*46+((k*7)%4)}cqw;top:${2+r*Math.min(gap,13.4)}cqw;--r:${((k*37)%14)-7}deg;z-index:${k}"><i></i><b>${s[0]}</b><small>${s[1]}</small></div>`; }).join('');
    const top=D.top[0]||['',0]; const tm=top[5]!==undefined?!!top[5]:D.music;
    const rows=[['A',14],['B',16],['C',18],['D',18],['E',18],['F',16]];
    const seatRows=!D.seat?'':rows.map((r,ri)=>`<div><i class="rl">${ri+1}</i>${Array.from({length:r[1]},(_,si)=>{ const me = D.seat && (ri+1===Math.min(D.seat.row,rows.length) && si+1===Math.min(D.seat.num,r[1])); return `<i class="${me?'me':((ri*7+si*3)%5? 'tk':'')}"></i>`; }).join('')}</div>`).join('');
    return [
      { cls:'a1', dur:4000, html:`${marq(`${name}   ${D.year}   `,'',30)}${marq(`ANUL MEU PE SCENĂ   `,'rev fill',52)}${marq(`${D.events===1?'O SEARĂ':D.events+' SERI'}   `,'',124)}${marq(`${name}   ${D.year}   `,'rev',146)}
        <div class="cv pop d1"><img src="${LOGO_C}" alt="AmBilet"><div class="k">Recap, povestea mea</div><div class="yr">${D.year}<em>.</em></div><div class="h" style="font-size:7cqw">${D.events===1?'O seară. Și ce seară.':D.events+' seri. Fiecare cu povestea ei.'}</div></div>` },
      { cls:'a2', dur:4400, html:`<div class="safe"><div class="k up d1">Capitolul 1: Începutul</div><div class="h up d2" style="margin-top:2cqw">Totul a început într-o ${D.first.wd}, cu <em>${D.first.artist}</em>.</div><div class="sub up d3" style="margin-top:2cqw">${D.first.venue}</div></div>
        <div class="cal"><div class="rings"><i></i><i></i><i></i><i></i></div><div data-pages></div><div class="note">${D.events===1?'prima mea seară. sigur nu ultima.':`prima seară din ${D.events}. nu ultima.`}</div></div>`,
        enter(s){ const box=s.querySelector('[data-pages]'), note=s.querySelector('.note'); note.classList.remove('in');
          const seq=[]; for(let m=0;m<=D.first.mi;m++){ const days = m<D.first.mi ? [1,15] : [1,Math.ceil(D.first.d/2),D.first.d]; days.forEach(dd=>seq.push([m,dd])); }
          box.innerHTML=seq.map(([m,dd],k)=>`<div class="pg" style="z-index:${100-k}"><div class="mo">${MONTHS[m]} ${D.year}</div><div class="dn"><b>${dd}</b><span>${k===seq.length-1?D.first.wd:''}</span></div></div>`).join('');
          const pages=[...box.children]; pages.forEach((pg,k)=>{ if(k<pages.length-1) setTimeout(()=>pg.classList.add('fly'), reduce?0:900+k*260); });
          setTimeout(()=>note.classList.add('in'), reduce?0:900+pages.length*260+300); } },
      { cls:'a3', dur:4600, html:`<div class="safe"><div class="k up d1">Capitolul 2: Colecția</div><div style="display:flex;align-items:flex-end;gap:3cqw;margin-top:5cqw"><div class="cnt up d2" data-c>0</div><div class="h up d3" style="font-size:6.6cqw;padding-bottom:1.4cqw">${D.events===1?'seară.':'seri.'}<br>${pl(D.tickets,'Un bilet','bilete')}.</div></div></div>
        <div class="board" style="height:${boardH}cqw">${stubs}</div>`,
        enter(s){ countUp(s.querySelector('[data-c]'),D.events,1400,400); [...s.querySelectorAll('.stub')].forEach((t,k)=>{ t.classList.remove('in'); setTimeout(()=>t.classList.add('in'), reduce?0:600+k*170); }); } },
      (D.early||D.spont) && { cls:'a4', dur:4600, html:`<div class="safe" style="z-index:2"><div class="k up d1">Capitolul 3: Cum îmi aleg serile</div><div class="h up d2" style="margin-top:2cqw">${D.early?`Planific din timp.<br><em>${D.spont?'Dar uneori nu.':'Și mi-a ieșit.'}</em>`:'Mă hotărăsc pe loc.<br><em>Și nu regret.</em>'}</div></div>
        <div class="lock up d3" style="z-index:2"><div class="t">21:47</div><div class="d">${D.lock||''}</div></div>
        ${D.early?`<div class="ntf" style="top:89cqw;z-index:2"><img src="${LOGO_C}" alt=""><div class="tx"><div><span>AmBilet</span><span>acum ${D.early.days} de zile</span></div><b>Biletele pentru ${D.early.artist} sunt la tine</b><span>Le-am luat ${D.early.when}. Cine se trezește devreme…</span></div></div>`:''}
        ${D.spont?`<div class="ntf" style="top:116cqw;z-index:2"><img src="${LOGO_C}" alt=""><div class="tx"><div><span>AmBilet</span><span>acum</span></div><b>${D.spont.artist}, în seara asta</b><span>Hotărât cu ${D.spont.hours} ore înainte. Cea mai bună idee a săptămânii.</span></div></div>`:''}`,
        enter(s){ [...s.querySelectorAll('.ntf')].forEach((x,k)=>{ x.classList.remove('in'); setTimeout(()=>x.classList.add('in'), reduce?0:1500+k*900); }); } },
      D.top.length>0 && { cls:'a5', dur:5200, html:`<div class="safe"><div class="k up d1">Capitolul 4: Pe repeat</div><div class="h up d2" style="margin-top:2cqw;font-size:7cqw">Artistul meu al anului: <em>${top[0]}</em>.</div><div class="sub up d3" style="margin-top:1.4cqw">${top[1]===1?`Am fost la ${tm?'concertul':'spectacolul'} din ${top[6]||D.first.m}.`:`I-am văzut live de ${top[1]} ori.`}</div></div>
        ${tm?`<div class="deck pop d2"><div class="vinyl"></div><div class="label"><b>${top[0]}</b><small>live ${D.year}</small></div><div class="arm"><b></b><i></i><u></u></div></div>`:`<div class="mq pop d2"><div class="mq__in"><small>Pe afiș</small><b>${top[0]}</b><span>live ${D.year}</span></div></div>`}
        ${top[2]?`<div class="song up d4"><small>Piesa serii</small><b>„${top[2]}”</b><span>cea pe care a cântat-o toată sala</span></div>`:`<div class="song up d4"><small>Pe scenă, în fața mea</small><b>${top[1]===1?'O seară':top[1]+' seri'}</b><span>${top[1]===1?'și mi-a fost de ajuns ca să-i țin minte':'și de fiecare dată altfel'}</span></div>`}
        ${D.rank?`<div class="fan up d5"><i>${STAR}</i><div><b>Top ${D.rank}</b><span>dintre fanii ${top[0]} de pe AmBilet</span></div></div>`:''}
        <div class="rest up d6">${D.top.slice(1).map(t=>`<span class="pl"><b>${t[0]}</b><span>de ${t[1]} ${t[1]===1?'dată':'ori'}</span></span>`).join('')}</div>` },
      D.stops.length>0 && { cls:'a6', dur:5600, html:`<div class="safe"><div class="k up d1">Capitolul 5: Drumuri</div><div class="h up d2" style="margin-top:2cqw;font-size:7cqw">${D.mode==='ro'?`Am bătut ${D.cities.length} orașe pentru ${D.music?'muzică':'spectacole'}.`:(D.places.length===1?`O seară, o sală: <em>${D.places[0][0]}</em>.`:`N-am ieșit din ${D.city||'oraș'}. <em>L-am bătut tot.</em>`)}</div>
          ${D.km>0?`<div class="kmb up d3"><b data-km>0</b><span>${D.mode==='ro'?'km pe drum, în ordinea serilor':`km prin oraș, prin ${D.places.length} săli`}</span></div>`:`<div class="sub up d3" style="margin-top:1.4cqw">${D.city||'Orașul meu'}, într-un singur punct pe hartă. Cel mai important.</div>`}</div>
        <div class="mapbox">${D.mode==='ro'?svgRO():(D.buc?svgBuc():svgCity())}</div>`,
        enter(s){ runMap(s); } },
      D.seat && { cls:'a7', dur:4600, html:`<div class="safe"><div class="k up d1">Capitolul 6: Locul meu</div><div class="h up d2" style="margin-top:2cqw;font-size:7cqw">${D.events===1?`Locul meu: rândul ${D.seat.row}, la <em>${D.seat.artist}</em>.`:`Cel mai aproape de scenă: rândul ${D.seat.row}, la <em>${D.seat.artist}</em>.`}</div><div class="sub up d3" style="margin-top:1.4cqw">${D.seat.venue}. Am auzit tot. Am văzut tot.</div></div>
        <div class="hall up d3"><div class="beam"></div><div class="stg">scena</div><div class="seats">${seatRows}</div></div>`,
        enter(s){ const me=s.querySelector('.seats i.me'), hall=s.querySelector('.hall'); const old=hall.querySelector('.tag'); if(old) old.remove();
          setTimeout(()=>{ if(!me) return; const a=me.getBoundingClientRect(), b=hall.getBoundingClientRect(); const t=document.createElement('div'); t.className='tag'; t.textContent=`Rândul ${D.seat.row}, locul ${D.seat.num}`; hall.appendChild(t);
            t.style.left=(a.left-b.left+a.width/2-t.offsetWidth/2)+'px'; t.style.top=(a.top-b.top-t.offsetHeight-a.height*.9)+'px'; }, reduce?0:1400); } },
      { cls:'a8', dur:4400, html:`<div class="safe"><div class="k up d1">Capitolul 7: Cine sunt</div><div class="h up d2" style="margin-top:2cqw">Ca spectator, asta sunt eu.</div></div>
        <div class="lan up d3"><div class="strap"></div><div class="clip"></div><div class="card"><div class="hole"></div>
          <div class="row1"><img src="${LOGO_C}" alt="AmBilet"><span class="aa">ALL ACCESS ${D.year}</span></div>
          <div class="ph"><i>${D.ini}</i><div><b>${D.name}</b><small>${pl(D.events,'o seară','seri')}, ${pl(D.hours,'o oră','ore')} live</small></div></div>
          <div class="pn">${D.persona[0]}<br><em>${D.persona[1]}</em></div><div class="tr">${D.traits.map(t=>`<span>${t}</span>`).join('')}</div><div class="bc"></div></div></div>` },
      { cls:'a9', dur:12500, html:`<div class="credits"><div class="roll">
          <div class="grp"><div class="ttl">Anul meu<br>pe scenă <em>${D.year}</em></div></div>
          <div class="grp"><small>În rolul principal</small><b>${D.name}</b></div>
          <div class="grp"><small>Pe scenă</small><b>${D.lineup.flat().map(x=>x).join('<br>')}</b></div>
          <div class="grp"><small>Locații</small><b>${D.venues.join('<br>')}</b></div>
          ${top[2]?`<div class="grp"><small>Coloana sonoră</small><b>„${top[2]}”<br><i>${top[0]}</i></b></div>`:''}
          ${D.seat?`<div class="grp"><small>${D.events===1?'Locul meu':'Cel mai bun loc'}</small><b>Rândul ${D.seat.row}, locul ${D.seat.num}<br><i>${D.seat.artist}</i></b></div>`:''}
          <div class="grp"><small>Durata</small><b>${pl(D.hours,'o oră','ore')} de ${D.music?'muzică':'spectacol'} live<br>${pl(D.events,'o seară','seri')}, ${pl(D.tickets,'un bilet','bilete')}</b></div>
          ${D.events>1?`<div class="grp"><small>Ultima scenă, deocamdată</small><b>${D.last.artist}<br><i>${D.last.when}</i></b></div>`:`<div class="grp"><small>Data</small><b>${D.first.d} ${D.first.m}<br><i>${D.first.venue}</i></b></div>`}
          <div class="end"><span>o producție</span><img src="${LOGO_C}" alt="AmBilet" style="filter:drop-shadow(0 0 2.4cqw rgba(255,255,255,.28))"><span>ambilet.ro/recap</span></div>
        </div></div>`,
        enter(s){ const box=s.querySelector('.credits'), roll=s.querySelector('.roll'), end=s.querySelector('.end'); if(roll._a) roll._a.cancel();
          const H=box.offsetHeight, R=roll.offsetHeight, E=end.offsetHeight; const to=(H/2-(R-E/2))-H;
          roll._a=roll.animate([{transform:'translateY(0)'},{transform:`translateY(${to}px)`}],{duration:reduce?1:10500,easing:'cubic-bezier(.3,0,.6,1)',fill:'forwards'}); } }
    ].filter(Boolean).map((sl,i,arr)=>sl);
  }
  // numerotarea capitolelor după ce dispar cele fără date
  function renumber(list){ let c=0; return list.map(sl=>({...sl, html:sl.html.replace(/Capitolul \d+:/,()=>`Capitolul ${++c}:`)})); }

  /* ---------- Model B ---------- */
  function buildB(){
    return [{ dur:13000, html:`<div class="bg"></div>
      <div class="cap"><div class="k">Recap ${D.year}</div><div class="h">Anul meu, la bon.</div><div class="u2">ambilet.ro<u>/recap</u></div></div>
      <div class="camclip"><div class="cam">
        <div class="desk2"></div>
        <div class="paper paper2"><div class="roll2">
          <div class="hd"><img src="${LOGO_C}" alt="AmBilet"><b>BON FISCAL DE EMOȚII</b><small>${D.name}, ${D.year}, casa nr. 1</small></div>
          ${D.receipt.map(r=>`<div class="ln"><span>${r[0]}</span><b>${r[1]}</b><em>${r[2]}</em></div>`).join('')}
          <div class="sum"><div><span>${D.events===1?'Seară':'Seri'}</span><span>${D.events}</span></div><div><span>Bilete</span><span>${D.tickets}</span></div><div><span>Ore de ${D.music?'muzică':'spectacol'} live</span><span>${D.hours}</span></div>${D.km>0?`<div><span>Km făcuți</span><span>${fmt(D.km)}</span></div>`:''}<div class="tot"><span>REGRETE</span><span>0</span></div><div class="note"><span>Rest de primit: amintiri</span></div><div class="stamp2">Achitat<br>în aplauze</div></div>
          <div class="barc"></div>
        </div></div>
        <div class="printer"><div class="top"><div class="slot"></div></div><div class="face"><img src="${LOGO_C}" alt="AmBilet"><span class="led"></span></div></div>
      </div></div>
      <div class="url">ambilet.ro<u>/recap</u></div>`,
      enter(s){
        const U=s.offsetHeight/177.8, cam=s.querySelector('.cam'), paper=s.querySelector('.paper2'), roll=s.querySelector('.roll2'), pr=s.querySelector('.printer'), st=s.querySelector('.stamp2'), cap=s.querySelector('.cap'), sum=s.querySelector('.sum');
        st.classList.remove('go'); cap.classList.remove('go'); s.querySelector('.url').classList.remove('gone');
        const full=roll.offsetHeight, steps=Math.max(14,D.receipt.length+10);
        const slot=115.6*U, anchorY=133*U, cx=50*U, room=(133-54)*U;      // ecranul are loc între 54 și 133 cqw
        let last={sc:1,ty:0}; const at=(sc,tx,ty)=>{ last={sc,ty}; cam.style.transform=`translate(${tx}px,${ty}px) scale(${sc})`; };
        cam.style.transition='none'; at(1,0,0); paper.style.height='0px';
        pr.classList.add('busy');
        let k=0; const iv=setInterval(()=>{ k++; const h=roll.offsetHeight*k/steps; paper.style.height=h+'px';
          // camera se îndepărtează exact cât să încapă tot bonul plus imprimanta
          const sc=Math.min(1, room/(h+(133-115.6)*U)); at(sc, cx-cx*sc, anchorY-anchorY*sc);
          if(k>=steps){ clearInterval(iv); pr.classList.remove('busy');
            // apoi se apropie de totaluri și cade ștampila
            // poziția reală a totalurilor, în coordonatele scenei (nu cele de la început: fontul poate schimba înălțimea bonului)
            const r=sum.getBoundingClientRect(), sb=s.getBoundingClientRect(), py=(r.top+r.height/2-sb.top-last.ty)/last.sc, s2=1.22, qy=92*U;
            setTimeout(()=>{ s.querySelector('.url').classList.add('gone'); cam.style.transition=reduce?'none':'transform 1.3s cubic-bezier(.6,0,.2,1)'; at(s2, cx-cx*s2, qy-py*s2); }, 400);
            setTimeout(()=>st.classList.add('go'), reduce?0:1900);
            setTimeout(()=>cap.classList.add('go'), reduce?0:2400); } }, reduce?1:Math.round(7000/steps));
        p_iv=iv;
      } }];
  }
  let p_iv=null;

  /* ---------- Model D: pașaportul de spectator ---------- */
  function buildD(){
    const stamps=D.receipt.map((r,k)=>({d:r[0], v:(r[2]||'').split(',')[0]||r[1], a:r[1], c:(((D.stubs[k]||[])[1]||'').split(', ')[1]||'')}));
    const shapes=['circ','rect','oval','hex'], inks=['ink-r','ink-b','ink-o'];
    const cols=4, rows=Math.ceil(stamps.length/cols), fewS=stamps.length<=2;
    const st=stamps.map((x,k)=>{ const c=k%cols, r=Math.floor(k/cols); const city=x.c;
      return `<div class="stp ${shapes[(k*3)%4]} ${inks[(k*5)%3]}" style="left:${fewS?(stamps.length===1?33:20+k*30):3+c*21.5+((k*7)%3)}cqw;top:${fewS?28:3+r*(64/Math.max(rows,1))+((k*11)%4)}cqw;--r:${((k*41)%34)-17}deg"><small>${city}</small><b>${x.v}</b><span>${x.d}.${D.year}</span></div>`; }).join('');
    const mrz1=`P<ROUAMBILET<<${D.name.toUpperCase()}<<${'<'.repeat(30)}`.slice(0,40);
    const mrz2=`${D.events}SERI${D.hours}ORE${D.year}<<${D.persona[0].toUpperCase()}<<${'<'.repeat(30)}`.slice(0,40);
    const n=new Set(stamps.map(x=>x.v)).size, nc=new Set(stamps.map(x=>x.c).filter(Boolean)).size;
    return [
      { cls:'d1', dur:3800, html:`<div class="safe"><div class="k up d1">Recap ${D.year}</div><div class="h up d2" style="margin-top:2cqw">Pașaportul meu<br>de <em>spectator</em>.</div></div>
        <div class="pp pop d2"><div class="emb"><img class="lg" src="${LOGO_W}" alt="AmBilet"><b>PAȘAPORT</b><small>DE SPECTATOR</small><i class="crest"></i><span>${D.year}</span></div></div>` },
      { cls:'d2', dur:4600, html:`<div class="safe"><div class="k up d1">Pagina de date</div>${D.taste?`<div class="h up d2" style="margin-top:2cqw;font-size:7cqw">Am gusturi născute în <em>${D.taste.year}</em>.</div><div class="sub up d3" style="margin-top:1.4cqw">Atunci a apărut „${D.taste.song}”, piesa mea a anului.</div>`:`<div class="h up d2" style="margin-top:2cqw;font-size:7cqw">Spectator din <em>${D.since}</em>.</div><div class="sub up d3" style="margin-top:1.4cqw">Primul meu bilet pe AmBilet, primul rând din pașaport.</div>`}</div>
        <div class="dpage up d3"><div class="dh"><img src="${LOGO_C}" alt="AmBilet"><span>Pașaport de spectator</span></div>
          <div class="dg"><div class="ph"><i>${D.ini}</i></div><div class="fl">
            <div><small>Nume</small><b>${D.name.toUpperCase()}</b></div>
            <div><small>Categorie</small><b>${D.persona[0]} ${D.persona[1]}</b></div>
            ${D.taste?`<div><small>Vârsta gusturilor</small><b>${pl(D.year-D.taste.year,'un an','ani')}</b></div>`:`<div><small>Pe AmBilet din</small><b>${D.since}</b></div>`}
            <div><small>Seri în ${D.year}</small><b>${D.events}</b></div></div></div>
          <div class="mrz"><div>${mrz1.replace(/</g,"&lt;")}</div><div>${mrz2.replace(/</g,"&lt;")}</div></div></div>` },
      { cls:'d3', dur:6200, html:`<div class="safe"><div class="k up d1">Vize</div><div class="h up d2" style="margin-top:2cqw;font-size:7cqw">${stamps.length===1?`Am prima ștampilă în pașaport. <em>${stamps[0].v}</em>.`:`Am strâns ${stamps.length} ștampile în ${pl(n,'o sală','săli')}${nc>1?` și ${nc} orașe`:''}.`}</div></div>
        <div class="spread up d2"><div class="pgl"></div><div class="pgr"></div>${st}</div>`,
        enter(s){ [...s.querySelectorAll('.stp')].forEach((x,k)=>{ x.classList.remove('in'); setTimeout(()=>x.classList.add('in'), reduce?0:700+k*330); }); } },
      D.twin && D.twin.shared>=3 && { cls:'d4', dur:5200, html:`<div class="safe"><div class="k up d1">Viză specială</div><div class="h up d2" style="margin-top:2cqw;font-size:7.4cqw">Am un <em>geamăn de ${D.music?'concert':'spectacol'}</em>.</div><div class="sub up d3" style="margin-top:1.4cqw">Cineva de pe AmBilet a fost la ${D.twin.shared} din cele ${D.events} seri ale mele. Încă nu știu cine e.</div></div>
        <div class="visa pop d3"><div class="vh"><b>VIZĂ: GEAMĂN DE ${D.music?'CONCERT':'SPECTACOL'}</b><img src="${LOGO_C}" alt="AmBilet"></div>
          <div class="pair2"><i class="me2">${D.ini}</i><div class="ln2"><span>${D.twin.shared} seri împreună</span></div><i class="tw">?</i></div>
          <div class="vf"><span>Probabil am stat la câțiva metri unul de altul.</span><b>Valabilă: ${D.year}</b></div></div>` },
      { cls:'d5', dur:3800, html:`<div class="safe"><div class="h up d1" style="text-align:center">Am paginile pregătite<br>pentru <em>${D.year+1}</em>.</div><div class="durl up d3"><img src="${LOGO_C}" alt="AmBilet"><span>ambilet.ro<u>/recap</u></span></div></div>
        <div class="pp small pop d2"><div class="emb"><img class="lg" src="${LOGO_W}" alt="AmBilet"><b>PAȘAPORT</b><small>DE SPECTATOR</small><i class="crest"></i><span>${D.year+1}</span></div><div class="again">Valabil<br>și în ${D.year+1}</div></div>` }
    ].filter(Boolean);
  }

  /* ---------- Model C ---------- */
  function buildC(){
    return [{ dur:10000, html:`<div class="wall"></div><div class="old o1"></div><div class="old o2"></div>
      <div class="poster">
        <div class="head"><div class="kick">AmBilet prezintă</div><div class="title">${D.music?'Festivalul meu':'Stagiunea mea'}<em>ediția ${D.name}, ${D.year}</em></div><div class="dates">${D.events===1?`${D.first.d} ${D.first.m}, o singură seară`:`ianuarie – decembrie, ${D.events} seri`}</div></div>
        <div class="lineup">${D.lineup.map((r,k)=>`<div class="row r${k+1}">${r.map((n,j)=>`${j?'<span class="dot">/</span>':''}<span>${n}</span>`).join('')}</div>`).join('')}</div>
        <div class="info">
          <div class="stg"><small>Scenele mele</small><div>${D.venues.map(v=>`<span>${v}</span>`).join('')}</div></div>
          <div class="met"><div><b>${D.events}</b><span>${D.events===1?'seară':'seri'}</span></div><div><b>${D.hours}h</b><span>live</span></div>${D.km>0?`<div><b>${fmt(D.km)}</b><span>km</span></div>`:`<div><b>${D.tickets}</b><span>${D.tickets===1?'bilet':'bilete'}</span></div>`}${D.rank?`<div><b>${D.rank}</b><span>top fani</span></div>`:`<div><b>${D.venues.length}</b><span>${D.venues.length===1?'sală':'săli'}</span></div>`}</div>
          <div class="spon"><span>Partener oficial al serilor mele</span><img src="${LOGO_C}" alt="AmBilet"></div>
        </div>
      </div>
      <div class="tape t1"></div><div class="tape t2"></div><div class="tape t3"></div><div class="tape t4"></div>`,
      enter(s){ const sp=[...s.querySelectorAll('.row span')]; sp.forEach(x=>x.classList.remove('in')); let k=0; [...s.querySelectorAll('.row')].reverse().forEach(row=>[...row.querySelectorAll('span')].forEach(x=>{ setTimeout(()=>x.classList.add('in'), reduce?0:400+k*220); k++; })); } },
      { dur:4200, html:`<div class="wall"></div><div class="cend"><div class="stk pop d1"><img src="${LOGO_C}" alt="AmBilet"><div class="k" style="color:var(--mut);opacity:1">Afișul anului meu</div><div class="u">ambilet.ro<u>/recap</u></div></div><div class="h up d3" style="text-align:center;text-shadow:0 1cqw 3cqw rgba(0,0,0,.6)">${D.music?(D.events===1?'O seară, un festival întreg.':D.events+' seri, un singur festival.'):(D.events===1?'O seară, o stagiune întreagă.':D.events+' seri, o singură stagiune.')}<br><em>Al meu.</em></div></div>` }];
  }



  const BUILD={A:()=>buildA().map(sl=>({...sl, html:sl.html.replace(/Capitolul \d+: /,'')})),B:buildB,C:buildC,D:buildD};
  // datele de la server → forma folosită de modele
  function prep(r){
    const d=Object.assign({},r);
    d.ini=r.initials||'★'; d.name=r.name||'Spectator'; d.handle='';
    d.mode=r.mode==='city'?'buc':'ro';
    d.stops=r.stops||[]; d.places=r.places||[]; d.cities=r.cities||[]; d.venues=r.venues||[]; d.top=r.top||[];
    d.music=r.music===true; d.city=r.city||((r.cities||[]).length===1?r.cities[0]:'');
    if((r.cities||[]).length<=1 && (r.stops||[]).length) d.mode='buc';
    d.buc=/^bucure[sș]ti$/i.test((d.city||'').trim());
    // linkurile vechi nu știu tipul serilor: fără muzică, trăsătura și persona rămân neutre
    if(!d.music){ d.traits=(r.traits||[]).map(t=>t==='eu și muzica'?'eu și scena':t); if(r.persona_key==='drumuri') d.persona=['Pe drumuri','după spectacole']; }
    d.receipt=r.receipt||[]; d.stubs=r.stubs||[]; d.lineup=r.lineup||[[],[],[],[]];
    if(r.early) d.early=Object.assign({},r.early,{when:`cu ${pl(r.early.days,'o zi','zile')} înainte`});
    return d;
  }
  window.AmbRecap={
    mount(el,model,data,opts){ opts=opts||{}; D=prep(data); const cls={A:'A',B:'B',C:'C',D:'D'}[model]||'A'; const p=Player(el,BUILD[cls]||BUILD.A,cls); p.loop=!!opts.loop; return p; },
    // piesa de fond: patru pe fiecare tip de spectator, câte una pe model (Mixkit, vezi assets/audio/recap/LICENTA.txt)
    track(key,model){ const ok=['drumuri','club','stadion','primul_rand','fidel','cortina','standup','curios','inceput','familie']; const k=ok.includes(key)?key:'curios'; return `/assets/audio/recap/${k}-${({A:1,B:2,C:3,D:4})[model]||1}.mp3`; }
  };
})();
