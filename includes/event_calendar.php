<?php
// Vietnamese civil calendar (UTC+7). Astronomical lunar conversion follows
// the new-moon / solar-longitude method described by Ho Ngoc Duc:
// https://www.informatik.uni-leipzig.de/~duc/amlich/calrules.html
function event_jd(int $day, int $month, int $year): int {
    $a = intdiv(14-$month,12); $y=$year+4800-$a; $m=$month+12*$a-3;
    return $day+intdiv(153*$m+2,5)+365*$y+intdiv($y,4)-intdiv($y,100)+intdiv($y,400)-32045;
}
function event_new_moon(int $k): int {
    $t=$k/1236.85; $t2=$t*$t; $t3=$t2*$t; $r=M_PI/180;
    $jd=2415020.75933+29.53058868*$k+0.0001178*$t2-0.000000155*$t3;
    $jd+=0.00033*sin((166.56+132.87*$t-0.009173*$t2)*$r);
    $m=(359.2242+29.10535608*$k-0.0000333*$t2-0.00000347*$t3)*$r;
    $mp=(306.0253+385.81691806*$k+0.0107306*$t2+0.00001236*$t3)*$r;
    $f=(21.2964+390.67050646*$k-0.0016528*$t2-0.00000239*$t3)*$r;
    $jd+=(0.1734-0.000393*$t)*sin($m)+0.0021*sin(2*$m)-0.4068*sin($mp)+0.0161*sin(2*$mp)
        -0.0004*sin(3*$mp)+0.0104*sin(2*$f)-0.0051*sin($m+$mp)-0.0074*sin($m-$mp)
        +0.0004*sin(2*$f+$m)-0.0004*sin(2*$f-$m)-0.0006*sin(2*$f+$mp)+0.001*sin(2*$f-$mp)+0.0005*sin(2*$mp+$m);
    $delta=$t < -11 ? 0.001+0.000839*$t+0.0002261*$t2-0.00000845*$t3-0.000000081*$t*$t3
        : -0.000278+0.000265*$t+0.000262*$t2;
    return (int)floor($jd-$delta+0.5+7/24);
}
function event_sun_sector(int $jd): int {
    $t=($jd-2451545.5-7/24)/36525; $r=M_PI/180;
    $m=(357.52910+35999.05030*$t-0.0001559*$t*$t-0.00000048*$t*$t*$t)*$r;
    $l=280.46645+36000.76983*$t+0.0003032*$t*$t;
    $l+=(1.914600-0.004817*$t-0.000014*$t*$t)*sin($m)+(0.019993-0.000101*$t)*sin(2*$m)+0.000290*sin(3*$m);
    $angle=$l*$r; $angle-=2*M_PI*floor($angle/(2*M_PI));
    return (int)floor($angle/M_PI*6);
}
function event_month11(int $year): int {
    $k=(int)floor((event_jd(31,12,$year)-2415021)/29.530588853);
    $nm=event_new_moon($k);
    return event_sun_sector($nm)>=9 ? event_new_moon($k-1) : $nm;
}
function event_lunar_date(int $day, int $month, int $year): DateTimeImmutable {
    $a=event_month11($month<11 ? $year-1 : $year);
    $b=event_month11($month<11 ? $year : $year+1);
    $offset=($month-11+12)%12; $k=(int)floor(0.5+($a-2415021.076998695)/29.530588853);
    if ($b-$a>365) {
        $previous=-1; $i=1;
        do { $sector=event_sun_sector(event_new_moon($k+$i)); if($sector===$previous) break; $previous=$sector; $i++; } while($i<14);
        if($offset >= $i-1) $offset++;
    }
    $jd=event_new_moon($k+$offset)+$day-1;
    return (new DateTimeImmutable('2000-01-01',new DateTimeZone('Asia/Ho_Chi_Minh')))->modify(($jd-2451545).' days');
}
function shop_event_calendar(int $year): array {
    if($year<1900 || $year>2100) throw new RuntimeException('Năm sự kiện phải từ 1900 đến 2100.');
    $events=[];
    $add=static function(string $key,string $name,DateTimeImmutable $date,string $kind,int $days=1) use (&$events,$year): void {
        if((int)$date->format('Y')!==$year) return;
        $events[$key]=['key'=>$key,'name'=>$name,'kind'=>$kind,'date'=>$date->format('Y-m-d'),
            'starts_at'=>$date->format('Y-m-d\T00:00'),'expires_at'=>$date->modify('+'.$days.' days')->format('Y-m-d\T00:00')];
    };
    $fixed=[
        '01-01'=>'Tết Dương lịch','01-09'=>'Ngày Học sinh – Sinh viên Việt Nam','02-03'=>'Ngày thành lập Đảng',
        '02-14'=>'Valentine','02-27'=>'Ngày Thầy thuốc Việt Nam','03-08'=>'Quốc tế Phụ nữ',
        '03-15'=>'Ngày Quyền của người tiêu dùng','03-20'=>'Ngày Quốc tế Hạnh phúc','03-26'=>'Ngày thành lập Đoàn',
        '04-21'=>'Ngày Sách và Văn hóa đọc Việt Nam','04-22'=>'Ngày Trái Đất','04-30'=>'Ngày Giải phóng miền Nam',
        '05-01'=>'Quốc tế Lao động','05-19'=>'Ngày sinh Chủ tịch Hồ Chí Minh','06-01'=>'Quốc tế Thiếu nhi',
        '06-28'=>'Ngày Gia đình Việt Nam','07-27'=>'Ngày Thương binh – Liệt sĩ','08-19'=>'Cách mạng Tháng Tám',
        '09-02'=>'Quốc khánh','09-05'=>'Khai giảng năm học','10-10'=>'Ngày Chuyển đổi số quốc gia',
        '10-13'=>'Ngày Doanh nhân Việt Nam','10-20'=>'Ngày Phụ nữ Việt Nam','10-31'=>'Halloween',
        '11-11'=>'Ngày Độc thân / Siêu sale 11.11','11-19'=>'Ngày Quốc tế Nam giới','11-20'=>'Ngày Nhà giáo Việt Nam',
        '12-12'=>'Siêu sale 12.12','12-22'=>'Ngày thành lập Quân đội nhân dân Việt Nam','12-24'=>'Đêm Giáng sinh','12-25'=>'Giáng sinh',
        '12-31'=>'Đón năm mới',
        '03-03'=>'Ngày Truyền thống Bộ đội Biên phòng',
        '03-14'=>'Valentine trắng', '03-21'=>'Ngày Quốc tế Rừng',
        '03-22'=>'Ngày Nước thế giới', '03-27'=>'Ngày Thể thao Việt Nam',
        '04-01'=>'Cá tháng Tư', '04-07'=>'Ngày Sức khỏe thế giới',
        '04-18'=>'Ngày Người khuyết tật Việt Nam',
        '05-07'=>'Chiến thắng Điện Biên Phủ', '05-15'=>'Ngày Quốc tế Gia đình',
        '05-18'=>'Ngày Khoa học và Công nghệ Việt Nam',
        '06-05'=>'Ngày Môi trường thế giới', '06-08'=>'Ngày Đại dương thế giới',
        '06-21'=>'Ngày Báo chí Cách mạng Việt Nam',
        '07-11'=>'Ngày Dân số thế giới', '07-28'=>'Ngày thành lập Công đoàn Việt Nam',
        '08-12'=>'Ngày Quốc tế Thanh niên',
        '09-21'=>'Ngày Quốc tế Hòa bình', '09-27'=>'Ngày Du lịch thế giới',
        '10-01'=>'Ngày Quốc tế Người cao tuổi', '10-04'=>'Ngày Toàn dân phòng cháy chữa cháy',
        '10-05'=>'Ngày Nhà giáo thế giới', '10-16'=>'Ngày Lương thực thế giới',
        '11-09'=>'Ngày Pháp luật Việt Nam', '11-18'=>'Ngày thành lập Mặt trận Tổ quốc Việt Nam',
        '11-23'=>'Ngày Di sản văn hóa Việt Nam',
        '12-01'=>'Ngày Thế giới phòng chống AIDS', '12-03'=>'Ngày Quốc tế Người khuyết tật',
        '12-19'=>'Ngày Toàn quốc kháng chiến',
    ];
    foreach($fixed as $md=>$name) $add('solar-'.$md,$name,new DateTimeImmutable("$year-$md"),'Dương lịch');
    for($m=1;$m<=10;$m++) {
        $md=sprintf('%02d-%02d',$m,$m);
        $add('sale-'.$md,'Ngày mua sắm '."$m.$m",new DateTimeImmutable("$year-$md"),'Mua sắm');
    }
    foreach([['01-01','Tết Nguyên đán',5],['01-15','Tết Nguyên tiêu',1],['03-03','Tết Hàn thực',1],
        ['03-10','Giỗ Tổ Hùng Vương',1],['04-15','Lễ Phật đản',1],['05-05','Tết Đoan ngọ',1],
        ['07-07','Thất Tịch',1],['07-15','Lễ Vu Lan / Rằm tháng Bảy',1],['08-15','Tết Trung thu',1],
        ['12-23','Ông Công Ông Táo',1]] as [$md,$name,$days]) {
        [$m,$d]=array_map('intval',explode('-',$md));
        foreach([$year-1,$year] as $lunarYear) $add('lunar-'.$md,$name,event_lunar_date($d,$m,$lunarYear),'Âm lịch '.$d.'/'.$m,$days);
    }
    $add('mothers-day','Ngày của Mẹ',new DateTimeImmutable("second sunday of May $year"),'Chủ nhật thứ hai tháng 5');
    $add('fathers-day','Ngày của Cha',new DateTimeImmutable("third sunday of June $year"),'Chủ nhật thứ ba tháng 6');
    // Campaign dates are distinct from the annually announced public holiday schedule.
    foreach ([$year,$year+1] as $lunarYear) {
        $add('lunar-new-years-eve','Giao thừa / Tất niên',event_lunar_date(1,1,$lunarYear)->modify('-1 day'),'Trước mùng 1 Tết');
    }
    $add('thanksgiving','Lễ Tạ ơn',new DateTimeImmutable("fourth thursday of November $year"),'Thứ Năm thứ tư tháng 11');
    $blackFriday=(new DateTimeImmutable("fourth thursday of November $year"))->modify('+1 day');
    $add('black-friday','Black Friday',$blackFriday,'Sau Lễ Tạ ơn');
    $add('cyber-monday','Cyber Monday',$blackFriday->modify('+3 days'),'Sau Black Friday');
    uasort($events,static fn($a,$b)=>strcmp($a['date'],$b['date']) ?: strcmp($a['key'],$b['key']));
    return $events;
}
