<?php

$menu_id=$_GET['menu_id'];
$ret_row=$_GET['ret_row'];
$ret_col=$_GET['ret_col'];

$a=0;
$b=0;
$c=0;
$color='ffffff';
print "<table><tbody><tr>";
while ($a<'257') {
	$a=dechex($a);
	$b=dechex($b);
	$c=dechex($c);
	if (strlen($a)<2)$a='0'.$a;
	if (strlen($b)<2)$b='0'.$b;
	if (strlen($c)<2)$c='0'.$c;
	if ($b=='00' && $c=='00') $color='ffffff';
	elseif ($b=='99' && $c=='00') $color='000000';
	print "<td style=\"width:100px;height 50px;text-align:center;color:#$color;background-color:#$a$b$c\"><a style=\"text-decoration:none;color:$color;\" href=\"../systemdata/posmenuer.php?menu_id=$menu_id&ret_row=$ret_row&ret_col=$ret_col&farvekode=$a$b$c\">$a$b$c</a></td>";
	$a=hexdec($a);
	$b=hexdec($b);
	$c=hexdec($c);
	$c+=51;
	if ($c>256) {
		$c=0;
		$b+=51;
		print ("</tr><tr>");
	}
	if ($b>256) {
		$b=0;
		$a+=51;
	}
}
print "</tbody></table>";
?>