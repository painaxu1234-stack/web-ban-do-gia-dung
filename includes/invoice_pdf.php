<?php
// Small PDF 1.4 writer for plain-text invoices, with an embedded local Unicode
// TrueType font. No HTML execution, remote assets or network dependencies.
final class ShopInvoicePdf {
    private string $font;
    private array $tables=[],$widths=[],$glyphs=[],$used=[],$pages=[];
    private int $units,$ascent,$descent,$metrics,$cmap;
    private array $box;
    private string $content='';
    private float $y=48;
    private function u16(int $offset): int {return unpack('n',substr($this->font,$offset,2))[1];}
    private function s16(int $offset): int {$v=$this->u16($offset);return $v>32767?$v-65536:$v;}
    private function u32(int $offset): int {return unpack('N',substr($this->font,$offset,4))[1];}
    public function __construct() {
        $paths=[(string)app_env('INVOICE_FONT_PATH'),getenv('WINDIR').'/Fonts/arial.ttf','/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf'];
        $file='';foreach($paths as $path){if($path!==''&&is_file($path)&&is_readable($path)){$file=$path;break;}}
        if(!$file)throw new RuntimeException('Chưa có phông PDF tiếng Việt. Vui lòng dùng bản in hoặc cấu hình INVOICE_FONT_PATH.');
        $this->font=file_get_contents($file);
        if(substr($this->font,0,4)!=="\x00\x01\x00\x00")throw new RuntimeException('Phông PDF cần là TrueType (.ttf).');
        for($i=0;$i<$this->u16(4);$i++){$at=12+16*$i;$this->tables[substr($this->font,$at,4)]=$this->u32($at+8);}
        foreach(['head','hhea','hmtx','cmap','glyf'] as $table)if(!isset($this->tables[$table]))throw new RuntimeException('Phông PDF không đủ dữ liệu TrueType.');
        $head=$this->tables['head'];$this->units=$this->u16($head+18);
        $this->box=array_map(fn($offset)=>$this->scale($this->s16($head+$offset)),[36,38,40,42]);
        $hhea=$this->tables['hhea'];$this->ascent=$this->scale($this->s16($hhea+4));$this->descent=$this->scale($this->s16($hhea+6));$this->metrics=$this->u16($hhea+34);
        $base=$this->tables['cmap'];$this->cmap=0;
        for($i=0;$i<$this->u16($base+2);$i++){$at=$base+4+8*$i;$sub=$base+$this->u32($at+4);if($this->u16($sub)===4&&in_array($this->u16($at),[0,3],true)){$this->cmap=$sub;if($this->u16($at)===3&&$this->u16($at+2)===1)break;}}
        if(!$this->cmap)throw new RuntimeException('Phông PDF không hỗ trợ Unicode BMP.');
    }
    private function scale(int $value): int {return (int)round($value*1000/$this->units);}
    private function glyph(int $code): int {
        if(isset($this->glyphs[$code]))return $this->glyphs[$code];
        $n=intdiv($this->u16($this->cmap+6),2);$end=$this->cmap+14;$start=$end+2*$n+2;$delta=$start+2*$n;$range=$delta+2*$n;$gid=0;
        for($i=0;$i<$n;$i++){
            if($code>$this->u16($end+2*$i))continue;
            $first=$this->u16($start+2*$i);if($code<$first)break;
            $d=$this->s16($delta+2*$i);$r=$this->u16($range+2*$i);
            if($r===0)$gid=($code+$d)&65535;
            else{$gid=$this->u16($range+2*$i+$r+2*($code-$first));if($gid)$gid=($gid+$d)&65535;}
            break;
        }
        return $this->glyphs[$code]=$gid;
    }
    private function width(int $code): int {
        if(!isset($this->widths[$code]))$this->widths[$code]=$this->scale($this->u16($this->tables['hmtx']+4*min($this->glyph($code),$this->metrics-1)));
        return $this->widths[$code];
    }
    private function textWidth(string $text,int $size): float {
        $sum=0;foreach(mb_str_split($text) as $char)$sum+=$this->width(mb_ord($char));return $sum*$size/1000;
    }
    public function line(string $text,int $size=11): void {
        $text=preg_replace('/[^\x{0020}-\x{FFFF}\n]/u',' ',$text);
        $text=preg_replace('/[\x{007F}-\x{009F}]/u',' ',$text);
        foreach(explode("\n",$text) as $paragraph){
            $line='';foreach(mb_str_split($paragraph) as $char){if($line!==''&&$this->textWidth($line.$char,$size)>495){$this->draw(rtrim($line),$size);$line='';}$line.=$char;}
            $this->draw($line,$size);
        }
    }
    private function draw(string $line,int $size): void {
        if($this->y+$size*1.6>785){$this->pages[]=$this->content;$this->content='';$this->y=48;}
        foreach(mb_str_split($line) as $char)$this->used[mb_ord($char)]=true;
        $hex=strtoupper(bin2hex(mb_convert_encoding($line,'UTF-16BE','UTF-8')));
        $this->content.=sprintf("BT /F1 %d Tf 0.12 0.23 0.19 rg 1 0 0 1 48 %.2F Tm <%s> Tj ET\n",$size,842-$this->y-$size,$hex);
        $this->y+=$size*1.65;
    }
    public function rule(): void {
        if($this->y>770){$this->pages[]=$this->content;$this->content='';$this->y=48;}
        $this->y+=9;$this->content.=sprintf("0.85 0.9 0.85 RG 0.5 w 48 %.2F m 547 %.2F l S\n",842-$this->y,842-$this->y);$this->y+=14;
    }
    private function color(string $hex): string {
        return sprintf('%.3F %.3F %.3F',hexdec(substr($hex,0,2))/255,hexdec(substr($hex,2,2))/255,hexdec(substr($hex,4,2))/255);
    }
    private function textCommand(string $text,float $x,float $top,int $size=10,string $color='243D34',bool $bold=false,string $align='left'): string {
        $text=preg_replace('/[^\x{0020}-\x{FFFF}]|[\x{007F}-\x{009F}]/u',' ',$text);
        if($align==='right')$x-=$this->textWidth($text,$size);
        if($align==='center')$x-=$this->textWidth($text,$size)/2;
        foreach(mb_str_split($text) as $char)$this->used[mb_ord($char)]=true;
        $hex=strtoupper(bin2hex(mb_convert_encoding($text,'UTF-16BE','UTF-8')));
        return sprintf("q %s rg %s RG BT /F1 %d Tf %s 1 0 0 1 %.2F %.2F Tm <%s> Tj ET Q\n",
            $this->color($color),$this->color($color),$size,$bold?'2 Tr 0.23 w':'0 Tr',$x,842-$top-$size,$hex);
    }
    private function textAt(string $text,float $x,float $top,int $size=10,string $color='243D34',bool $bold=false,string $align='left'): void {
        $this->content.=$this->textCommand($text,$x,$top,$size,$color,$bold,$align);
    }
    private function boxAt(float $x,float $top,float $width,float $height,string $fill): void {
        $this->content.=sprintf("q %s rg %.2F %.2F %.2F %.2F re f Q\n",$this->color($fill),$x,842-$top-$height,$width,$height);
    }
    private function lineAt(float $x,float $right,float $top,string $color='E2E9E5',float $weight=.5): void {
        $this->content.=sprintf("q %s RG %.2F w %.2F %.2F m %.2F %.2F l S Q\n",$this->color($color),$weight,$x,842-$top,$right,842-$top);
    }
    private function wrapText(string $text,float $width,int $size): array {
        $text=str_replace(["\r\n","\r"],"\n",$text);$lines=[];
        foreach(explode("\n",$text) as $paragraph){
            $line='';$words=preg_split('/\s+/u',trim($paragraph),-1,PREG_SPLIT_NO_EMPTY);
            foreach($words as $word){
                $next=$line===''?$word:$line.' '.$word;
                if($line!==''&&$this->textWidth($next,$size)>$width){$lines[]=$line;$line='';}
                if($this->textWidth($word,$size)>$width){
                    foreach(mb_str_split($word) as $char){
                        if($line!==''&&$this->textWidth($line.$char,$size)>$width){$lines[]=$line;$line='';}
                        $line.=$char;
                    }
                }else{$line=$line===''?$word:$line.' '.$word;}
            }
            $lines[]=$line;
        }
        return $lines;
    }
    private function paragraphAt(string $text,float $x,float $top,float $width,int $size=10,string $color='62746A',bool $bold=false): float {
        foreach($this->wrapText($text,$width,$size) as $line){$this->textAt($line,$x,$top,$size,$color,$bold);$top+=$size*1.45;}
        return $top;
    }
    private function newInvoicePage(string $code): void {
        $this->pages[]=$this->content;$this->content='';
        $this->textAt('GIA DỤNG SHOP',44,33,11,'126B5E',true);
        $this->textAt('Hóa đơn '.$code,551,35,9,'6C7D76',false,'right');
        $this->lineAt(44,551,58);$this->y=78;
    }
    private function invoiceTableHeader(float $top): void {
        $this->boxAt(44,$top,507,27,'EFF5F1');
        $this->textAt('Sản phẩm',56,$top+8,9,'607C6A',true);
        $this->textAt('SL',328,$top+8,9,'607C6A',true,'center');
        $this->textAt('Đơn giá',433,$top+8,9,'607C6A',true,'right');
        $this->textAt('Thành tiền',539,$top+8,9,'607C6A',true,'right');
        $this->y=$top+27;
    }
    public function renderInvoice(array $invoice): void {
        $order=$invoice['order'];$code=invoice_code($order);
        $this->boxAt(44,38,31,31,'E8F3ED');
        $this->content.="q 0.07 0.42 0.36 RG 1.3 w 51 787 m 59.5 794 l 68 787 l S 53 788 m 53 778 l 66 778 l 66 788 l S 58 778 m 58 784 l 62 784 l 62 778 l S Q\n";
        $this->textAt('GIA DỤNG SHOP',86,38,13,'243D34',true);
        $this->textAt('Gia dụng cho mọi tổ ấm',86,56,8,'6C7D76');
        $this->textAt('Hỗ trợ đơn hàng',551,39,8,'6C7D76',false,'right');
        $this->textAt('036.553.9435',551,53,10,'446457',true,'right');
        $this->textAt('CHỨNG TỪ ĐƠN HÀNG',44,80,8,'6C7D76',true);
        $this->textAt('Hóa đơn bán hàng',44,95,25,'203B30',true);
        $label=order_payment_label($order['payment_status']);
        $paid=$order['payment_status']==='paid';$badgeWidth=$this->textWidth($label,8)+18;
        $this->boxAt(44,128,$badgeWidth,19,$paid?'EAF5EE':'FFF6E4');
        $this->textAt($label,53,133,8,$paid?'1C774D':'99712B',true);
        $this->textAt('Mã đơn hàng',551,93,8,'6C7D76',false,'right');
        $this->textAt($code,551,106,14,'243D34',true,'right');
        $this->textAt('Ngày đặt: '.date('d/m/Y H:i',strtotime($order['created_at'])),551,132,9,'6C7D76',false,'right');
        $this->lineAt(44,551,160,'126B5E',1.1);
        $left=[['THÔNG TIN KHÁCH HÀNG',8,'6C7D76',true],[(string)$order['fullname'],12,'203E32',true],[(string)$order['phone'],10,'62746A',false]];
        if(!empty($order['email']))$left[]=[(string)$order['email'],9,'62746A',false];
        $right=[[$order['shipping_method']==='pickup'?'THÔNG TIN NHẬN HÀNG':'ĐỊA CHỈ NHẬN HÀNG',8,'6C7D76',true],[(string)$order['shipping_address'],10,'354F43',false],[order_shipping_label($order),9,'6C7D76',false]];
        $height=static function(array $rows,ShopInvoicePdf $pdf):float{
            $total=0;foreach($rows as [$text,$size])$total+=count($pdf->wrapText($text,232,$size))*$size*1.45+6;return $total;
        };
        $this->y=180;
        if(max($height($left,$this),$height($right,$this))>235){
            // Unusually long addresses flow across pages instead of covering the items.
            foreach([$left,$right] as $rows){
                foreach($rows as [$text,$size,$color,$bold]){
                    foreach($this->wrapText($text,507,$size) as $line){
                        if($this->y+$size*1.45>748)$this->newInvoicePage($code);
                        $this->textAt($line,44,$this->y,$size,$color,$bold);$this->y+=$size*1.45;
                    }
                    $this->y+=6;
                }
                $this->y+=12;
            }
        }else{
            $ends=[];foreach([44=>$left,319=>$right] as $x=>$rows){
                $at=180;foreach($rows as [$text,$size,$color,$bold])$at=$this->paragraphAt($text,$x,$at,232,$size,$color,$bold)+6;
                $ends[]=$at;
            }
            $this->y=max($ends);
        }
        $rowHeight=static function(array $item,ShopInvoicePdf $pdf):float{
            $height=20+count($pdf->wrapText($item['name'],242,10))*14.5;
            foreach([trim((string)$item['variant']),order_item_delivery_label($item)] as $detail){if($detail!=='')$height+=count($pdf->wrapText($detail,242,9))*13.05+3;}
            return $height;
        };
        if($this->y+125+(!empty($invoice['items'])?$rowHeight($invoice['items'][0],$this):0)>752)$this->newInvoicePage($code);
        $top=$this->y+12;$this->boxAt(44,$top,507,43,'F4F7F5');
        $this->textAt('Phương thức thanh toán',56,$top+8,8,'6C7D76');
        $this->textAt(invoice_payment_method($order['payment_method']),56,$top+22,10,'355347',true);
        $this->textAt('Trạng thái đơn hàng',331,$top+8,8,'6C7D76');
        $this->textAt(order_status_label($order['status']),331,$top+22,10,'355347',true);
        $this->textAt('Chi tiết sản phẩm',44,$top+63,11,'243D34',true);
        $this->textAt(count($invoice['items']).' mặt hàng',551,$top+65,8,'6C7D76',false,'right');
        $this->invoiceTableHeader($top+86);
        $voucher=trim((string)($order['voucher_code']??''));$voucherLines=$voucher!==''?$this->wrapText('Mã '.$voucher,128,8):[];
        $summaryHeight=163+count($voucherLines)*11;
        foreach($invoice['items'] as $index=>$item){
            $name=$this->wrapText($item['name'],242,10);
            $variant=trim((string)$item['variant']);$delivery=order_item_delivery_label($item);
            $details=[];if($variant!=='')$details[]=$variant;if($delivery!=='')$details[]=$delivery;
            $itemHeight=$rowHeight($item,$this);
            $last=$index===array_key_last($invoice['items']);
            if($this->y+$itemHeight+($last?20+$summaryHeight:0)>($last?774:752)){
                $this->newInvoicePage($code);$this->invoiceTableHeader($this->y);
            }
            $rowTop=$this->y;$at=$rowTop+12;
            foreach($name as $line){$this->textAt($line,56,$at,10,'284D3B',true);$at+=14.5;}
            foreach($details as $detail){$at+=3;$at=$this->paragraphAt($detail,56,$at,242,9,'6C7D76');}
            $this->textAt((string)(int)$item['quantity'],328,$rowTop+12,10,'355347',false,'center');
            $this->textAt(invoice_money((float)$item['price']),433,$rowTop+12,9,'355347',false,'right');
            $this->textAt(invoice_money((int)$item['quantity']*(float)$item['price']),539,$rowTop+12,9,'284D3B',true,'right');
            $this->y=$rowTop+$itemHeight;$this->lineAt(44,551,$this->y);
        }
        if($this->y+20+$summaryHeight>774)$this->newInvoicePage($code);
        $top=$this->y+20;
        $thanksEnd=$this->paragraphAt('Cảm ơn bạn đã tin chọn Gia Dụng Shop.',44,$top+7,234,10,'355347',true);
        $this->paragraphAt('Vui lòng giữ hóa đơn và mã đơn hàng để thuận tiện khi cần hỗ trợ hoặc bảo hành.',44,$thanksEnd+8,230,9,'6C7D76');
        $at=$top;
        foreach([['Tạm tính',$invoice['subtotal']],['Giảm giá',$invoice['discount']],['Vận chuyển',$invoice['shipping']]] as [$label,$amount]){
            $this->textAt($label,320,$at,10,'74847B');
            $this->textAt(($label==='Giảm giá'&&$amount>0?'-':'').invoice_money($amount),551,$at,10,'355347',false,'right');
            $at+=20;
            if($label==='Giảm giá'&&$voucherLines){foreach($voucherLines as $line){$this->textAt($line,320,$at-6,8,'688170');$at+=11;}}
        }
        $this->boxAt(310,$at+3,241,46,'EDF6F0');
        $this->textAt('Tổng cộng',322,$at+20,10,'11664C',true);
        $total=invoice_money($invoice['total']);$totalSize=18;
        while($totalSize>12&&$this->textWidth($total,$totalSize)>148)$totalSize--;
        $this->textAt($total,539,$at+15,$totalSize,'11664C',true,'right');
        $this->y=$at+65;$this->lineAt(44,551,$this->y);
        $this->y=$this->paragraphAt('Chứng từ được xuất từ đơn hàng đã lưu. Trạng thái thanh toán được ghi ở đầu hóa đơn.',44,$this->y+10,507,8,'86938B');
        $this->paragraphAt('Không thay thế hóa đơn điện tử có mã của cơ quan thuế.',44,$this->y+3,507,8,'86938B');
    }
    public function output(): string {
        $pages=[...$this->pages,$this->content];$objects=[];
        foreach($pages as $i=>&$page){
            $page.="q 0.89 0.92 0.9 RG 0.4 w 44 42 m 551 42 l S Q\n";
            $page.=$this->textCommand('Gia Dụng Shop',44,810,8,'7C8C82');
            $page.=$this->textCommand('Trang '.($i+1).' / '.count($pages),551,810,8,'7C8C82',false,'right');
        }
        unset($page);
        $add=static function(string $body)use(&$objects):int{$objects[]=$body;return count($objects);};
        $stream=static fn(string $data,string $dict='')=>'<< '.$dict.' /Length '.strlen($data)." >>\nstream\n".$data."\nendstream";
        $catalog=$add('');$pagesId=$add('');
        $fontFile=$add($stream(gzcompress($this->font),' /Filter /FlateDecode /Length1 '.strlen($this->font)));
        $descriptor=$add('<< /Type /FontDescriptor /FontName /ShopInvoiceFont /Flags 32 /FontBBox ['.implode(' ',$this->box).'] /ItalicAngle 0 /Ascent '.$this->ascent.' /Descent '.$this->descent.' /CapHeight '.$this->ascent.' /StemV 80 /FontFile2 '.$fontFile.' 0 R >>');
        foreach(str_split('0123456789/') as $char)$this->used[ord($char)]=true;
        $map=str_repeat("\0",131072);$widths='';$unicode=[];ksort($this->used);
        foreach(array_keys($this->used) as $code){$gid=pack('n',$this->glyph($code));$map[2*$code]=$gid[0];$map[2*$code+1]=$gid[1];$widths.=$code.' ['.$this->width($code).'] ';$unicode[]=sprintf('<%04X> <%04X>',$code,$code);}
        $gidMap=$add($stream(gzcompress($map),'/Filter /FlateDecode'));
        $cid=$add('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /ShopInvoiceFont /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor '.$descriptor.' 0 R /DW 1000 /W ['.$widths.'] /CIDToGIDMap '.$gidMap.' 0 R >>');
        $cmap="/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /ShopInvoiceUnicode def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
        foreach(array_chunk($unicode,100) as $chunk)$cmap.=count($chunk)." beginbfchar\n".implode("\n",$chunk)."\nendbfchar\n";
        $cmap.="endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $toUnicode=$add($stream($cmap));
        $font=$add('<< /Type /Font /Subtype /Type0 /BaseFont /ShopInvoiceFont /Encoding /Identity-H /DescendantFonts ['.$cid.' 0 R] /ToUnicode '.$toUnicode.' 0 R >>');
        $kids=[];
        foreach($pages as $i=>$content){
            $body=$add($stream($content));$kids[]=$add('<< /Type /Page /Parent '.$pagesId.' 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '.$font.' 0 R >> >> /Contents '.$body.' 0 R >>');
        }
        $objects[$catalog-1]='<< /Type /Catalog /Pages '.$pagesId.' 0 R >>';
        $objects[$pagesId-1]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',array_map(fn($id)=>$id.' 0 R',$kids)).'] >>';
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
        foreach($objects as $i=>$object){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$object."\nendobj\n";}
        $xref=strlen($pdf);$pdf.='xref'."\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
        foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
        return $pdf.'trailer << /Size '.(count($objects)+1).' /Root '.$catalog." 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
