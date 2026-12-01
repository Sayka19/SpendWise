<?php
require_once __DIR__.'/../includes/auth_check.php';
require_user();
$page_title='Reports';
$uid=(int)$_SESSION['user_id'];
header('Cache-Control: no-store, private');
send_csp(true);   // the PDF export library (html2canvas) injects an unnonced <style> element; see send_csp() in auth_check.php
function report_date($s){ if(!is_string($s)) return false; $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s); return $d && $d->format('Y-m-d')===$s && $s>='1000-01-01' && $s<='9999-12-31'; }
$from=$_GET['from']??''; $to=$_GET['to']??'';
/* Weekly / monthly presets: ?period=week|month&ref=YYYY-MM-DD (any day inside the wanted period) */
$preset=$_GET['period']??''; $preset=in_array($preset,['week','month'],true)?$preset:''; $prev_ref=$next_ref=null;
if($preset!==''){
 $ref=$_GET['ref']??''; $today=new DateTimeImmutable('today');
 $refDate=(is_string($ref)&&report_date($ref))?new DateTimeImmutable($ref):$today;
 if($preset==='week'){ $ps=$refDate->modify('monday this week'); $pe=$ps->modify('+6 days'); $pp=$ps->modify('-7 days'); $pn=$ps->modify('+7 days'); }
 else { $ps=$refDate->modify('first day of this month'); $pe=$ps->modify('last day of this month'); $pp=$ps->modify('-1 month'); $pn=$ps->modify('+1 month'); }
 $from=$ps->format('Y-m-d'); $to=$pe->format('Y-m-d');
 if($ps->format('Y')>1000) $prev_ref=$pp->format('Y-m-d');
 if($pn<=$today && $pn->format('Y')<9999) $next_ref=$pn->format('Y-m-d');
}
$error='';
if(!is_string($from)||!is_string($to)||($from!==''&&!report_date($from))||($to!==''&&!report_date($to))||($from!==''&&$to!==''&&$from>$to)){$error='Select a valid date range. Showing all records instead.';$from='';$to='';}
$start=$from!==''?$from:'1000-01-01'; $end=$to!==''?$to:'9999-12-31';
$period=($from!==''&&$to!=='')?date('d M Y',strtotime($from)).' – '.date('d M Y',strtotime($to)):($from!==''?'From '.date('d M Y',strtotime($from)):($to!==''?'Through '.date('d M Y',strtotime($to)):'All time'));
function report_rows($pdo,$sql,$args){$s=$pdo->prepare($sql);$s->execute($args);return $s->fetchAll();}
function report_csv_safe($v){$v=(string)$v;return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/u',$v)?"'".$v:$v;}
$args=[$uid,$start,$end];
$transactions=report_rows($pdo,"SELECT * FROM (SELECT i.id,i.income_date AS tx_date,'Income' AS kind,c.name AS category,COALESCE(i.source,'') AS description,COALESCE(i.note,'') AS note,i.amount FROM income i JOIN categories c ON c.id=i.category_id WHERE i.user_id=? AND i.income_date BETWEEN ? AND ? UNION ALL SELECT e.id,e.expense_date,'Expense',c.name,e.description,'',e.amount FROM expenses e JOIN categories c ON c.id=e.category_id WHERE e.user_id=? AND e.expense_date BETWEEN ? AND ?) t ORDER BY tx_date DESC,kind,id DESC",array_merge($args,$args));
if(($_GET['export']??'')==='csv'){
 if($error){http_response_code(400);exit('Invalid date range.');}
 header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="spendwise-transactions-'.($from?:'all-start').'-'.($to?:'all-end').'.csv"');
 $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Date','Type','Category','Description / Source','Note','Amount (BDT)']);
 foreach($transactions as $r)fputcsv($out,[$r['tx_date'],$r['kind'],report_csv_safe($r['category']),report_csv_safe($r['description']),report_csv_safe($r['note']),$r['amount']]);fclose($out);exit;
}
$totals=['Income'=>0,'Expense'=>0];$groups=['Income'=>[],'Expense'=>[]];$months=[];
foreach($transactions as $r){$k=$r['kind'];$a=(float)$r['amount'];$totals[$k]+=$a;$c=$r['category'];$groups[$k][$c]=($groups[$k][$c]??0)+$a;$m=substr($r['tx_date'],0,7);if(!isset($months[$m]))$months[$m]=['Income'=>0,'Expense'=>0];$months[$m][$k]+=$a;}
ksort($months);foreach($groups as &$g)arsort($g);unset($g);
$savings=report_rows($pdo,"SELECT g.title,g.target_amount,g.status,COALESCE(SUM(gc.amount),0) AS contributed FROM savings_goals g LEFT JOIN goal_contributions gc ON gc.goal_id=g.id AND gc.contribution_date BETWEEN ? AND ? WHERE g.user_id=? GROUP BY g.id,g.title,g.target_amount,g.status ORDER BY g.title",[$start,$end,$uid]);
$budgets=report_rows($pdo,"SELECT b.year,b.month,c.name,b.limit_amount,COALESCE(SUM(e.amount),0) AS spent FROM budgets b JOIN categories c ON c.id=b.category_id LEFT JOIN expenses e ON e.user_id=b.user_id AND e.category_id=b.category_id AND e.expense_date>=DATE_ADD(MAKEDATE(b.year,1),INTERVAL b.month-1 MONTH) AND e.expense_date<DATE_ADD(MAKEDATE(b.year,1),INTERVAL b.month MONTH) WHERE b.user_id=? AND (b.year*100+b.month) BETWEEN ? AND ? GROUP BY b.id,b.year,b.month,c.name,b.limit_amount ORDER BY b.year,b.month,c.name",[$uid,(int)str_replace('-','',substr($start,0,7)),(int)str_replace('-','',substr($end,0,7))]);
function report_pct($v,$max){return $max>0?max(0,min(100,100*$v/$max)):0;}
require __DIR__.'/../includes/user_header.php';
?>
<style nonce="<?= csp_nonce() ?>">
.report-bar{height:10px;background:#e7eeea;border-radius:8px;overflow:hidden}.report-bar span{display:block;height:100%;border-radius:8px}.report-section{break-inside:avoid}.report-amount{overflow-wrap:anywhere}@media print{.sidebar,.sidebar-overlay,.topbar,.report-controls,.alert,.no-print{display:none!important}.user-site .main-content{margin:0!important}.user-site .page-body{padding:0!important}.user-site{background:white!important}.card{box-shadow:none!important}.table-responsive{overflow:visible!important}.report-bar span{-webkit-print-color-adjust:exact;print-color-adjust:exact}tr{break-inside:avoid}thead{display:table-header-group}}
.pdf-only{display:none}@page{size:A4;margin:10mm}@media print{.pdf-only{display:block!important}body,.user-site{font-size:12px!important}.card,.card-body{padding:.5rem .75rem!important}.mb-3{margin-bottom:.6rem!important}.report-bar{height:7px}.report-section,.card{break-inside:avoid}.table td,.table th{padding:.25rem .4rem!important}}.report-month-grid{column-count:2;column-gap:1rem}.report-month-grid>div{break-inside:avoid}
</style>
<div class="d-flex justify-content-between align-items-center flex-wrap mb-3"><div class="no-print"><h4><?=$preset==='week'?'Weekly':($preset==='month'?'Monthly':'Financial')?> Report<?=$preset===''?'s':''?></h4><p class="text-muted mb-0">Review your income, expenses, budgets and savings.</p></div><div class="report-controls d-flex gap-2 flex-wrap"><a class="btn btn-success" href="?<?= e(http_build_query(['from'=>$from,'to'=>$to,'export'=>'csv'])) ?>"><i class="bi bi-download"></i> Export CSV</a><button type="button" id="downloadPdf" class="btn btn-success"><i class="bi bi-file-earmark-pdf"></i> Download PDF</button><button type="button" id="printReport" class="btn btn-outline-success"><i class="bi bi-printer"></i> Print</button></div></div>
<?php if($error):?><div class="alert alert-warning"><?=e($error)?></div><?php endif;?>
<div class="card card-body mb-3 report-controls"><div class="d-flex flex-wrap gap-2 align-items-center">
<a class="btn <?=$preset==='week'?'btn-success':'btn-outline-success'?>" href="?period=week">This week</a>
<a class="btn <?=$preset==='month'?'btn-success':'btn-outline-success'?>" href="?period=month">This month</a>
<a class="btn <?=$preset===''&&$from===''&&$to===''?'btn-secondary':'btn-outline-secondary'?>" href="reports.php">All time</a>
<?php if($preset!==''&&!$error):?><span class="ms-auto d-flex gap-2 align-items-center"><?php if($prev_ref):?><a class="btn btn-outline-secondary btn-sm" href="?<?=e(http_build_query(['period'=>$preset,'ref'=>$prev_ref]))?>" aria-label="Previous <?=e($preset)?>"><i class="bi bi-chevron-left"></i> Previous</a><?php endif;?><strong><?=e($period)?></strong><?php if($next_ref):?><a class="btn btn-outline-secondary btn-sm" href="?<?=e(http_build_query(['period'=>$preset,'ref'=>$next_ref]))?>" aria-label="Next <?=e($preset)?>">Next <i class="bi bi-chevron-right"></i></a><?php endif;?></span><?php endif;?>
</div></div>
<form method="get" class="card card-body mb-3 report-controls"><div class="row g-3 align-items-end"><div class="col-md-4"><label for="from" class="form-label">From (optional)</label><input type="date" id="from" name="from" class="form-control" value="<?=e($from)?>"></div><div class="col-md-4"><label for="to" class="form-label">To (optional)</label><input type="date" id="to" name="to" class="form-control" value="<?=e($to)?>"></div><div class="col-md-4 d-flex gap-2"><button class="btn btn-success flex-fill">Generate report</button><a href="reports.php" class="btn btn-outline-secondary">Reset</a></div></div></form>
<div id="reportArea">
<div class="pdf-only mb-3"><h3 class="mb-1">SpendWise Financial Report</h3><div class="text-muted">Prepared for <?=e($_SESSION['name'])?> · Generated <?=e(date('d M Y, h:i A'))?></div><hr></div>
<p class="text-muted">Period: <?=e($period)?> · BDT · <?=count($transactions)?> transactions</p>
<div class="row g-3 mb-3 report-grid"><?php foreach(['Total income'=>$totals['Income'],'Total expenses'=>$totals['Expense'],'Net balance'=>$totals['Income']-$totals['Expense'],'Savings contributed'=>array_sum(array_column($savings,'contributed'))] as $label=>$val):?><div class="col-sm-6 col-xl-3"><div class="card card-body h-100 report-section"><div class="text-muted small"><?=e($label)?></div><div class="fs-5 fw-semibold report-amount <?=$val<0?'text-danger':''?>"><?=money($val)?></div></div></div><?php endforeach;?></div>
<p class="small text-muted">Net balance = income minus expenses for the selected period. Savings contributions are shown separately and are not deducted again.</p>
<div class="row g-3 mb-3 report-grid"><?php foreach($groups as $kind=>$cats):?><div class="col-lg-6"><section class="card card-body h-100 report-section"><h5><?=e($kind)?> by category</h5><?php if(!$cats):?><p class="text-muted">No records for this period.</p><?php endif;?><?php foreach($cats as $name=>$val):?><div class="d-flex justify-content-between gap-2 mt-2"><span><?=e($name)?></span><strong><?=money($val)?></strong></div><div class="report-bar"><span class="<?=$kind==='Income'?'bg-success':'bg-danger'?>" style="width:<?=report_pct($val,$totals[$kind])?>%"></span></div><?php endforeach;?></section></div><?php endforeach;?></div>
<section class="card card-body mb-3"><h5>Monthly comparison</h5><p class="small text-muted">Only transactions within the selected dates; months without transactions are omitted.</p><?php $peak=max(array_merge([1],array_column($months,'Income'),array_column($months,'Expense')));?><div class="report-month-grid"><?php foreach($months as $month=>$m):?><div class="report-section mb-3"><strong><?=e(date('M Y',strtotime($month.'-01')))?></strong><?php foreach($m as $kind=>$v):?><div class="d-flex justify-content-between small"><span><?=e($kind)?></span><span><?=money($v)?></span></div><div class="report-bar mb-1"><span class="<?=$kind==='Income'?'bg-success':'bg-danger'?>" style="width:<?=report_pct($v,$peak)?>%"></span></div><?php endforeach;?></div><?php endforeach;?></div><?php if(!$months):?><p class="text-muted">No transactions in this period.</p><?php endif;?></section>
<section class="card card-body mb-3"><h5>Budget analysis</h5><p class="small text-muted">Full calendar month spending for budgets in months overlapping your selected dates.</p><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Month</th><th>Category</th><th>Limit</th><th>Spent</th><th>Remaining</th></tr></thead><tbody><?php foreach($budgets as $b):$remaining=$b['limit_amount']-$b['spent'];?><tr><td><?=e(sprintf('%04d-%02d',$b['year'],$b['month']))?></td><td><?=e($b['name'])?></td><td><?=money($b['limit_amount'])?></td><td><?=money($b['spent'])?></td><td class="<?=$remaining<0?'text-danger':'text-success'?>"><?=money($remaining)?></td></tr><?php endforeach;if(!$budgets):?><tr><td colspan="5" class="text-muted">No budgets for these months.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card card-body mb-3"><h5>Savings summary</h5><p class="small text-muted">Contributions within the selected dates; goal target and status are current values.</p><div class="table-responsive"><table class="table"><thead><tr><th>Goal</th><th>Target</th><th>Contributed this period</th><th>Current status</th></tr></thead><tbody><?php foreach($savings as $s):?><tr><td><?=e($s['title'])?></td><td><?=money($s['target_amount'])?></td><td><?=money($s['contributed'])?></td><td><?=e(ucfirst($s['status']))?></td></tr><?php endforeach;if(!$savings):?><tr><td colspan="4" class="text-muted">No savings goals.</td></tr><?php endif;?></tbody></table></div></section>
<section class="card card-body mb-3"><h5>Transaction details</h5><div class="table-responsive"><table class="table align-middle"><thead><tr><th>SL</th><th>Date</th><th>Type</th><th>Category</th><th>Description / Source</th><th>Note</th><th class="text-end">Amount</th></tr></thead><tbody><?php foreach($transactions as $i=>$r):?><tr><td><?=$i+1?></td><td><?=e(date('d M Y',strtotime($r['tx_date'])))?></td><td><?=e($r['kind'])?></td><td><?=e($r['category'])?></td><td><?=e($r['description'])?></td><td><?=e($r['note'])?></td><td class="text-end <?=$r['kind']==='Income'?'text-success':'text-danger'?>"><?=money($r['amount'])?></td></tr><?php endforeach;if(!$transactions):?><tr><td colspan="7" class="text-muted">No matching transactions.</td></tr><?php endif;?></tbody></table></div></section>
</div>
<script src="<?= BASE_URL ?>/assets/vendor/html2canvas/html2canvas.min.js"></script>
<script src="<?= BASE_URL ?>/assets/vendor/jspdf/jspdf.umd.min.js"></script>
<script nonce="<?= csp_nonce() ?>">
(function(){
 var btn=document.getElementById('downloadPdf'), area=document.getElementById('reportArea');
 var count=<?=count($transactions)?>, MAX=300, fileName=<?=json_encode(($from===''&&$to==='')?'spendwise-report-all-time.pdf':'spendwise-report-'.($from?:'start').'_to_'.($to?:'today').'.pdf')?>;
 var label=btn.innerHTML; document.getElementById('printReport').addEventListener('click',function(){ window.print(); });
 function reset(){ btn.disabled=false; btn.innerHTML=label; }

 btn.addEventListener('click',function(){
  if(!window.html2canvas||!window.jspdf){ alert('The PDF tool could not be loaded. Check your internet connection and try again.'); return; }
  if(count>MAX){ alert('This report has '+count+' transactions, which is too many for one PDF (limit '+MAX+'). Choose a shorter period, such as a week or a month.'); return; }
  btn.disabled=true; btn.innerHTML='<span class="spinner-border spinner-border-sm"></span> Preparing PDF...';

  /* Render an off-screen copy at a fixed width so the result does not depend on the screen size */
  var holder=document.createElement('div');
  holder.style.cssText='position:absolute;left:0;top:0;width:1000px;background:#fff;z-index:-1;padding:0 4px';
  var copy=area.cloneNode(true);
  copy.querySelectorAll('.pdf-only').forEach(function(el){ el.style.display='block'; });
  holder.appendChild(copy); document.body.appendChild(holder);
  var savedX=window.scrollX, savedY=window.scrollY; window.scrollTo(0,0);

  var SCALE=Math.max(0.8,Math.min(2,30000/Math.max(1,copy.offsetHeight))), cssWidth=0, cuts=[]; /* cuts = y positions (css px) where a page may safely end */
  html2canvas(copy,{scale:SCALE,useCORS:true,backgroundColor:'#ffffff',windowWidth:1200,scrollX:0,scrollY:0,
   onclone:function(doc,el){
    var top=el.getBoundingClientRect().top; cssWidth=el.getBoundingClientRect().width;
    el.querySelectorAll('tbody tr + tr, .report-section, #reportArea > section, #reportArea > .row > *').forEach(function(n){
     cuts.push(Math.round((n.getBoundingClientRect().top-top)*SCALE));
    });
   }
  }).then(function(canvas){
   var pdf=new window.jspdf.jsPDF({unit:'mm',format:'a4',orientation:'portrait'});
   var PW=210, PH=297, MX=8, MT=10, MB=14, contentW=PW-2*MX, contentH=PH-MT-MB;
   if(!canvas.width||!canvas.height) throw new Error("Empty render");
   var pxPerMm=canvas.width/contentW, pageH=Math.floor(contentH*pxPerMm);
   if(!(pageH>100)) throw new Error("Bad page size");
   cuts=cuts.filter(function(y,i,a){ return y>0&&y<canvas.height&&a.indexOf(y)===i; }).sort(function(a,b){return a-b;});
   var pages=[], y0=0;
   while(y0<canvas.height){
    var limit=y0+pageH, y1=Math.min(limit,canvas.height);
    if(limit<canvas.height){
     var best=0; cuts.forEach(function(c){ if(c>y0+pageH*0.3&&c<=limit) best=c; });
     if(best) y1=best;
    }
    pages.push([y0,y1]); y0=y1;
   }
   pages.forEach(function(p,i){
    var h=p[1]-p[0], slice=document.createElement('canvas'); slice.width=canvas.width; slice.height=h;
    var ctx=slice.getContext('2d'); ctx.fillStyle='#fff'; ctx.fillRect(0,0,slice.width,h);
    ctx.drawImage(canvas,0,p[0],canvas.width,h,0,0,canvas.width,h);
    if(i>0) pdf.addPage();
    pdf.addImage(slice.toDataURL('image/jpeg',0.95),'JPEG',MX,MT,contentW,h/pxPerMm);
    pdf.setFontSize(8); pdf.setTextColor(120);
    pdf.text('SpendWise  |  Page '+(i+1)+' of '+pages.length,PW/2,PH-6,{align:'center'});
   });
   pdf.save(fileName);
  }).catch(function(err){ console.error(err); alert('Could not create the PDF. Try a shorter period.'); })
  .then(function(){ holder.remove(); window.scrollTo(savedX,savedY); reset(); });
 });
})();
</script>
<?php require __DIR__.'/../includes/user_footer.php'; ?>