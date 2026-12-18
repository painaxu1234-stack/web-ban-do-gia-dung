<?php
// Shop tariff per separately packed unit, not a carrier API quote.
function marketplace_shipping_policy(): array {
    $money=static function(string $key,int $default): int {
        $value=filter_var(app_env($key,$default),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000000]]);
        if($value===false)throw new RuntimeException('Biểu phí vận chuyển chưa hợp lệ. Vui lòng liên hệ shop.');
        return $value;
    };
    return ['base'=>$money('RESALE_SHIPPING_BASE',30000),'extra'=>$money('RESALE_SHIPPING_EXTRA_KG',5000),'included_kg'=>2,'max_kg'=>30];
}
function marketplace_chargeable_kg(array $listing): int {
    return (int)ceil(max((int)$listing['weight_grams']/1000,((int)$listing['length_cm']*(int)$listing['width_cm']*(int)$listing['height_cm'])/5000));
}
function marketplace_package_fee(array $listing,?array $policy=null): int {
    if(($listing['fulfillment_mode']??'both')==='pickup')throw new RuntimeException('Người bán chỉ hỗ trợ nhận trực tiếp. Nhắn người bán để thống nhất địa điểm và thời gian.');
    if(($listing['policy_version']??'')==='legacy')throw new RuntimeException('Người bán chưa xác nhận thông số đóng gói. Hiện hỗ trợ nhận trực tiếp; nhắn người bán để bổ sung thông tin giao hàng.');
    foreach(['weight_grams','length_cm','width_cm','height_cm'] as $field)if((int)($listing[$field]??0)<=0)throw new RuntimeException('Chưa đủ thông số đóng gói để tính phí giao hàng.');
    $policy??=marketplace_shipping_policy();$weight=marketplace_chargeable_kg($listing);
    if($weight<1||$weight>$policy['max_kg'])throw new RuntimeException('Kiện hàng vượt giới hạn giao tận nơi (30 kg tính cước). Vui lòng hẹn nhận trực tiếp với người bán.');
    return $policy['base']+max(0,$weight-$policy['included_kg'])*$policy['extra'];
}
function marketplace_shipping_options(PDO $pdo,array $items): array {
    if(!$items)return [];
    $quantities=[];foreach($items as $item)$quantities[(int)$item['product_id']]=($quantities[(int)$item['product_id']]??0)+(int)$item['qty'];
    $q=$pdo->prepare('SELECT * FROM resale_listings WHERE product_id IN ('.implode(',',array_fill(0,count($quantities),'?')).')');$q->execute(array_keys($quantities));$options=[];
    foreach($q->fetchAll() as $listing){
        if($listing['state']!=='approved')throw new RuntimeException('Một tin chợ đã ngừng bán. Vui lòng cập nhật giỏ hàng.');
        $fee=null;$reason='';
        try{$fee=marketplace_package_fee($listing);}catch(RuntimeException $error){$reason=$error->getMessage();}
        $pid=(int)$listing['product_id'];$qty=$quantities[$pid];
        $options[$pid]=['product_id'=>$pid,'listing_id'=>(int)$listing['id'],'title'=>$listing['title'],'qty'=>$qty,'unit_fee'=>$fee,'fee'=>$fee===null?null:$fee*$qty,'area'=>$listing['pickup_area'],'reason'=>$reason];
    }
    return $options;
}
function marketplace_shipping_quote(PDO $pdo,array $items,string $method='delivery',?array $selection=null): array {
    if(!in_array($method,['delivery','pickup'],true))throw new RuntimeException('Phương thức nhận hàng không hợp lệ.');
    $options=marketplace_shipping_options($pdo,$items);$fee=0;$packages=0;$lines=[];$fulfillment=[];$methods=[];
    if($selection!==null)foreach($selection as $pid=>$choice)if(!isset($options[$pid])||!is_string($choice)||!in_array($choice,['delivery','pickup'],true))throw new RuntimeException('Lựa chọn nhận hàng không hợp lệ. Vui lòng tải lại trang.');
    foreach($items as $item){
        $pid=(int)$item['product_id'];$option=$options[$pid]??null;
        $choice=$selection===null?$method:($option?($selection[$pid]??'delivery'):'delivery');
        $methods[$choice]=true;$fulfillment[$pid]=['method'=>$choice,'area'=>$choice==='pickup'&&$option?$option['area']:null];
    }
    foreach($options as $pid=>$option){
        $choice=$fulfillment[$pid]['method'];
        if($choice==='delivery'&&$option['fee']===null)throw new RuntimeException($option['title'].': '.$option['reason']);
        $cost=$choice==='pickup'?0:$option['fee'];$fee+=$cost;$packages+=$option['qty'];
        $lines[]=array_merge($option,['fee'=>$cost,'method'=>$choice]);
    }
    return ['fee'=>$fee,'packages'=>$packages,'lines'=>$lines,'fulfillment'=>$fulfillment,'method'=>count($methods)>1?'mixed':(array_key_first($methods)??'delivery'),'needs_address'=>isset($methods['delivery'])];
}
