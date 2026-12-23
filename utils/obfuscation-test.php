<?php

# Test the human and the obfuscated format of all example IBANs
#  - Exit status is 0 in case of success, or 1 in case of failure

# Engine configuration
#  - first we enable error display
ini_set('display_errors',1);
#  - next we ensure that all errors are displayed
ini_set('error_reporting',E_ALL);

# include the library itself
require_once(dirname(dirname(__FILE__)) . '/php-iban.php');

$tested = 0;
$errors = 0;
foreach(glob(dirname(__FILE__) . '/example-ibans/*') as $file) {
 foreach(file($file) as $line) {
  $iban = iban_to_machine_format($line);
  if($iban === '') { continue; }
  $tested++;

  # human format: the same characters, in groups of four
  $human = iban_to_human_format($iban);
  if(str_replace(' ','',$human) !== $iban || !preg_match('/^([A-Z0-9]{4} )*[A-Z0-9]{1,4}$/',$human)) {
   print "ERROR: the human format of $iban is '$human'\n";
   $errors++;
  }

  # obfuscated format: also in groups of four, but with only the country code and the
  # last four characters readable
  $obfuscated = iban_to_obfuscated_format($iban);
  $expected = '/^' . substr($iban,0,2) . '\*{' . (strlen($iban)-6) . '}' . substr($iban,-4) . '$/';
  if(!preg_match($expected,str_replace(' ','',$obfuscated)) || !preg_match('/^([A-Z0-9*]{4} )*[A-Z0-9*]{1,4}$/',$obfuscated)) {
   print "ERROR: the obfuscated format of $iban is '$obfuscated'\n";
   $errors++;
  }
 }
}

if($tested === 0) {
 print "ERROR: no example IBANs found.\n";
 exit(1);
}
print "Tested the human and obfuscated format of $tested IBANs, $errors errors.\n";
exit($errors === 0 ? 0 : 1);

?>
