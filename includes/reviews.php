<?php
function review_media_input(string $json,int $uid): array {
    $media=json_decode($json,true);
    if(!is_array($media)||count($media)>6)throw new RuntimeException('Danh sách ảnh/video không hợp lệ.');
    $images=[];$video='';$seen=[];
    foreach($media as $entry){
        if(!is_array($entry)||!is_string($entry['path']??null)||!is_string($entry['type']??null))throw new RuntimeException('Tệp đánh giá không hợp lệ.');
        $path=review_media_path($entry['path'],$uid,$entry['type']);
        if(isset($seen[$path]))throw new RuntimeException('Mỗi tệp chỉ được đính kèm một lần.');
        $seen[$path]=true;
        if($entry['type']==='image')$images[]=$path;
        else{if($video!=='')throw new RuntimeException('Mỗi đánh giá chỉ được đính kèm một video.');$video=$path;}
    }
    if(count($images)>5)throw new RuntimeException('Mỗi đánh giá chỉ được đính kèm tối đa năm ảnh.');
    return ['images'=>$images?json_encode($images):null,'video'=>$video];
}
function review_media_path(string $path,int $uid,string $type): string {
    if(!preg_match('~^assets/uploads/review/review_'.$uid.'_[0-9]+_[a-f0-9]{16}\.(jpg|jpeg|png|gif|webp|mp4|mov|webm)$~D',$path,$m)){throw new RuntimeException('Tệp đánh giá không thuộc tài khoản này.');}
    $image=in_array($m[1],['jpg','jpeg','png','gif','webp'],true);
    if(($type==='image')!==$image||!in_array($type,['image','video'],true)||!is_file(__DIR__.'/../'.$path)){throw new RuntimeException('Tệp đánh giá không hợp lệ.');}
    return $path;
}
function review_delete_media(array $review,?PDO $pdo=null): void {
    $paths=json_decode($review['images']??'[]',true);$paths=is_array($paths)?$paths:[];
    if(!empty($review['video'])){$paths[]=$review['video'];}
    foreach($paths as $path){
        if(!is_string($path)||!preg_match('~^assets/uploads/review/review_[0-9]+_[0-9]+_[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp|mp4|mov|webm)$~D',$path)){continue;}
        if($pdo){
            $q=$pdo->prepare('SELECT id FROM product_reviews WHERE video=? OR JSON_CONTAINS(images,JSON_QUOTE(?)) LIMIT 1');
            $q->execute([$path,$path]);
            if($q->fetchColumn())continue;
        }
        $root=realpath(__DIR__.'/../assets/uploads/review');$file=realpath(__DIR__.'/../'.$path);
        if($root&&$file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){@unlink($file);}
    }
}
