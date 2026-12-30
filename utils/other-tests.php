<?php

# additional tests library
#  - first we enable error display
ini_set('display_errors',1);
#  - next we ensure that all errors are displayed
ini_set('error_reporting',E_ALL);

# include the library itself
require_once(dirname(dirname(__FILE__)) . '/php-iban.php');

print "Other tests:\n";

# === verify_iban machine_format_only mode ===============================
$test_data = array(
			      # input					# machine_format_only?	# expected
			array('GB29 NWBK 6016 1331 9268 19',		true,			false),		# spaces present, machine_format_only mode
			array('GB29 NWBK 6016 1331 9268 19',		false,			true),		# spaces present, normal (relaxed) mode
			array('IBAN GB29-NWBK-6016-1331-9268 19',	true,			false),		# spaces + prefix + dashes, machine_format_only
			array('IBAN GB29-NWBK-6016-1331-9268 19',	false,			true),		# spaces + prefix + dashes, normal mode
			array('IIBAN GB29-NWBK-6016-1331-9268 19',	false,			true),		# spaces + prefix + dashes, normal mode
             );
$i=0;
foreach($test_data as $this_test) {
 print " - verify_iban() test #$i... ";
 
 if(verify_iban($this_test[0],$this_test[1]) !== $this_test[2]) {
  print "FAILED.\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === national checksum with a BBAN that does not match the country format ===
#  (a letter in place of a digit: no TypeError and no false 'true', but '')
$test_data = array(
			'ES912100041845020005133Q',	# Spain: TypeError on PHP 8 before
			'NO93860111179Q7',		# Norway: TypeError on PHP 8 before
			'BE6853900754703Q',		# Belgium: returned true before
			'NL91ABNA041716430Q',		# Netherlands: returned true before
             );
$i=0;
foreach($test_data as $this_test) {
 print " - national checksum BBAN format test #$i... ";
 if(iban_verify_nationalchecksum($this_test) !== '' || iban_find_nationalchecksum($this_test) !== '' || iban_set_nationalchecksum($this_test) !== '') {
  print "FAILED.\n";
  exit(1);
 }
 print "OK.\n";
 $i++;
}

# === swift_official field ===================================
print " - SWIFT official check for 'AA'... ";
if(iban_country_get_country_swift_official('AA')) {
 print "FAILED.\n";
 exit(1);
}
else {
 print "OK.\n";
}

print " - SWIFT official check for 'VG'... ";
if(!iban_country_get_country_swift_official('VG')) {
 print "FAILED.\n";
 exit(1);
}
else {
 print "OK.\n";
}

# === iban_to_human_format ===================================
# case of already in human format (unofficial country)
$test_data = array(     # input				=>			# expected output
			'AA11 0011 123Z 5678' 		=> 			'AA11 0011 123Z 5678',			# already done (unofficial country)
			'VG96VPVG0000012345678901' 	=> 			'VG96 VPVG 0000 0123 4567 8901',	# machine format (official country)
			' VG96VPVG0000012345678901 '	=>			'VG96 VPVG 0000 0123 4567 8901'		# as above, extra whitespace
                  );
$i=0;
foreach($test_data as $input=>$expected_output) {
 print " - iban_to_human_format() test #$i... ";
 $received_output = iban_to_human_format($input);
 if($received_output != $expected_output) {
  print "FAILED (expected '$expected_output', received '$received_output')\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === iban_get_nationalchecksum_part ========================
$test_data = array(	# input				=>	# expected output
			'AL47212110090000000235698741'	=>	'9',
			'ES9121000418450200051332'	=>	'45',
			'BE68 5390 0754 7034'		=>	'34'
	     );
$i=0;
foreach($test_data as $input=>$expected_output) {
 print " - iban_get_nationalchecksum_part() test #$i... ";
 $received_output = iban_get_nationalchecksum_part($input);
 if($received_output != $expected_output) {
  print "FAILED (expected '$expected_output', received '$received_output')\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === iban_country_get_iana ==================================
$test_data = array(	# input				=>	# expected output
			'AA'				=>	'',			# IIBAN has no IANA code
			'XK'				=>	'',			# Kosovo has no IANA code
			'BL'				=>	'',			# Saint Barthélemy has no IANA code
			'MF'				=>	'',			# Saint Martin (French Part) has no IANA code
			'MQ'				=>	'mq',			# Martinique is .mq
			'GB'				=>	'uk'			# Great Britain is .uk
	     );
$i=0;
foreach($test_data as $input=>$expected_output) {
 print " - iban_country_get_iana() test #$i... ";
 $received_output = iban_country_get_iana($input);
 if($received_output != $expected_output) {
  print "FAILED (expected '$expected_output', received '$received_output')\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === iban_country_get_iso3166 ==============================
$test_data = array(	# input				=>	# expected output
			'AA'				=>	'',			# IIBAN has no country
			'XK'				=>	'',			# Kosovo no longer ISO-allocated
			'GB'				=>	'GB'			# Great Britain has different IANA code, same ISO3166-1 alpha-2
	     );
$i=0;
foreach($test_data as $input=>$expected_output) {
 print " - iban_country_get_iso3166() test #$i... ";
 $received_output = iban_country_get_iso3166($input);
 if($received_output != $expected_output) {
  print "FAILED (expected '$expected_output', received '$received_output')\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === iban_country_is_sepa ===================================
$test_data = array(	# input				=>	# expected output
			'DE'				=>	true,			# Germany is SEPA
			'VA'				=>	true,			# Vatican City State is SEPA (SWIFT registry)
			'BI'				=>	false,			# Burundi is not SEPA
			'DJ'				=>	false,			# Djibouti is not SEPA
			'HN'				=>	false,			# Honduras is not SEPA
			'NI'				=>	false,			# Nicaragua is not SEPA
			'LY'				=>	false			# Libya is not SEPA
	     );
$i=0;
foreach($test_data as $input=>$expected_output) {
 print " - iban_country_is_sepa() test #$i... ";
 $received_output = (bool)iban_country_is_sepa($input);
 if($received_output !== $expected_output) {
  print "FAILED (expected '" . var_export($expected_output,true) . "', received '" . var_export($received_output,true) . "')\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
 $i++;
}

# === Belgian (BE) national checksum ============================
# The check is the BBAN (less the check) mod 97, as two digits.
# A remainder of 0 gives check '97'. A remainder below 10 keeps
# its leading zero.
$test_data = array(	# input				# expected national checksum
			array('BE54310000010897',		'97'),	# 3100000108 mod 97 = 0
			array('BE74310000011507',		'07'),	# 3100000115 mod 97 = 7
			array('BE68539007547034',		'34'),	# SWIFT registry example
             );
foreach($test_data as $this_test) {
 list($input,$expected) = $this_test;
 print " - Belgian national checksum for '$input'... ";
 $found = iban_find_nationalchecksum($input);
 if($found !== $expected) {
  print "FAILED (find: expected '$expected', received '$found')\n";
  exit(1);
 }
 if(iban_verify_nationalchecksum($input) !== true) {
  print "FAILED (verify did not return true)\n";
  exit(1);
 }
 # break the check, then set it again
 $broken = substr($input,0,-2) . ($expected == '11' ? '12' : '11');
 $fixed = iban_set_nationalchecksum($broken);
 if($fixed !== $input) {
  print "FAILED (set: expected '$input', received '$fixed')\n";
  exit(1);
 }
 print "OK.\n";
}

# === ISO 7064 MOD 97-10 national checksums =====================
# The check is 98 - ((BBAN less the check) x 100 mod 97), so it
# runs from '02' to '98'. Checks '97' and '98' must not wrap to
# '00' and '01'.
$test_data = array(	# input				# expected national checksum
			array('PT50000201231234567804697',	'97'),	# Portugal
			array('PT50000201231234567807898',	'98'),	# Portugal
			array('RS35260005601001601097',		'97'),	# Serbia
			array('SI56191000000102098',		'98'),	# Slovenia
			array('PT50000201231234567890154',	'54'),	# SWIFT registry example
			array('RS35908504100000769397',		'97'),	# Serbia, Narodna banka Srbije (908)
			array('RS35908500100012897798',		'98'),	# Serbia, Narodna banka Srbije (908)
			array('SI56010000000200097',		'97'),	# Slovenia, Bank of Slovenia (01)
			array('SI56010000000300007',		'07'),	# Slovenia, Bank of Slovenia (01)
             );
foreach($test_data as $this_test) {
 list($input,$expected) = $this_test;
 print " - ISO 7064 MOD 97-10 national checksum for '$input'... ";
 $found = iban_find_nationalchecksum($input);
 if($found !== $expected) {
  print "FAILED (find: expected '$expected', received '$found')\n";
  exit(1);
 }
 if(iban_verify_nationalchecksum($input) !== true) {
  print "FAILED (verify did not return true)\n";
  exit(1);
 }
 # break the check, then set it again
 $broken = substr($input,0,-2) . '11';
 $fixed = iban_set_nationalchecksum($broken);
 if($fixed !== $input) {
  print "FAILED (set: expected '$input', received '$fixed')\n";
  exit(1);
 }
 print "OK.\n";
}

# === Algerian (DZ) national checksum ===========================
# The RIB key is 97 - mod97(branch . account . '00'), as a two
# digit string (also when it is 10 or higher).
$test_data = array(	# input				# expected national checksum
			array('DZ5802100001018000010105',	'05'),
			array('DZ5802100104018000000493',	'93'),
             );
foreach($test_data as $this_test) {
 list($input,$expected) = $this_test;
 print " - Algerian national checksum for '$input'... ";
 $found = iban_find_nationalchecksum($input);
 if($found !== $expected) {
  print "FAILED (find: expected '$expected', received '" . var_export($found,true) . "')\n";
  exit(1);
 }
 if(iban_verify_nationalchecksum($input) !== true) {
  print "FAILED (verify did not return true)\n";
  exit(1);
 }
 # break the check, then set it again
 $broken = substr($input,0,-2) . '11';
 $fixed = iban_set_nationalchecksum($broken);
 if($fixed !== $input) {
  print "FAILED (set: expected '$input', received '$fixed')\n";
  exit(1);
 }
 print "OK.\n";
}

# === French overseas departments and territories ==============
# They use the French RIB key. The registry examples are built on
# the French example RIB, so their RIB key is '06'.
foreach(array('GF','GP','MQ','YT','RE','BL','MF','PM','TF','NC','PF','WF') as $country) {
 $input = iban_country_get_iban_example($country);
 print " - French RIB key for '$input'... ";
 $found = iban_find_nationalchecksum($input);
 if($found !== '06') {
  print "FAILED (find: expected '06', received '" . var_export($found,true) . "')\n";
  exit(1);
 }
 if(iban_verify_nationalchecksum($input) !== true) {
  print "FAILED (verify did not return true)\n";
  exit(1);
 }
 # break the check, then set it again
 $broken = substr($input,0,-2) . '11';
 if(iban_verify_nationalchecksum($broken) !== false) {
  print "FAILED (verify did not return false for '$broken')\n";
  exit(1);
 }
 $fixed = iban_set_nationalchecksum($broken);
 if($fixed !== $input) {
  print "FAILED (set: expected '$input', received '$fixed')\n";
  exit(1);
 }
 print "OK.\n";
}

# === iban_mistranscription_suggestions ==========================
# Some entries in mistranscriptions.txt continue on a second line
# (c-j: "L" / "S", c-o: "Q" / "R"). Each input below is a registry
# example with one character misread in this way.
$test_data = array(	# input					# expected suggestion
			array('MT84MALT011000012345MTLCAST001J',	'MT84MALT011000012345MTLCAST001S'),	# 'S' misread as 'J'
			array('GB07JOYD30963412345678',		'GB07LOYD30963412345678'),		# 'L' misread as 'J'
			array('OA58DOHB00001234567890ABCDEFG',	'QA58DOHB00001234567890ABCDEFG'),	# 'Q' misread as 'O'
			array('OO49AAAA1B31007593840000',		'RO49AAAA1B31007593840000'),		# 'R' misread as 'O'
             );
foreach($test_data as $this_test) {
 list($input,$expected) = $this_test;
 print " - iban_mistranscription_suggestions() for '$input'... ";
 $suggestions = iban_mistranscription_suggestions($input);
 if(!in_array($expected,$suggestions,true)) {
  print "FAILED (expected '$expected' in '" . implode(',',$suggestions) . "')\n";
  exit(1);
 }
 print "OK.\n";
}

# Every possible origin in mistranscriptions.txt is one character
#  (c-k and c-m end in a space, which used to add an empty origin)
print " - mistranscriptions are single characters... ";
_iban_load_mistranscriptions();
foreach($_iban_mistranscriptions as $character=>$origins) {
 foreach($origins as $origin) {
  if(strlen($origin) !== 1) {
   print "FAILED (origin '$origin' for '$character')\n";
   exit(1);
  }
 }
}
print "OK.\n";

# === 'IBAN' in front of the IBAN twice ==========================
# iban_to_machine_format() removes 'IBAN' only once, so the country is 'IB'.
# The getters agree with that country, and verify_iban() rejects the input.
$input = 'IBAN IBAN AT61 1904 3002 3457 3201';
$test_data = array(	# function			# expected
			array('iban_get_country_part',		'IB'),
			array('iban_get_bank_part',		''),
			array('iban_get_branch_part',		''),
			array('iban_get_account_part',		''),
			array('iban_get_nationalchecksum_part',	''),
			array('verify_iban',			false),
             );
foreach($test_data as $this_test) {
 list($function,$expected) = $this_test;
 print " - $function('$input')... ";
 $result = $function($input);
 if($result !== $expected) {
  print "FAILED (expected " . var_export($expected,true) . ", received " . var_export($result,true) . ")\n";
  exit(1);
 }
 print "OK.\n";
}

# === iban_mod97_10() with input that is not only digits =========
#  (with gmp this was a ValueError on PHP 8, without gmp '1AB' passed as '1')
foreach(array(false,true) as $disable_gmp) {
 $__disable_iiban_gmp_extension = $disable_gmp;
 foreach(array('12AB','1AB','',' 1') as $input) {
  print " - iban_mod97_10('$input')" . ($disable_gmp ? ' without gmp' : '') . "... ";
  if(iban_mod97_10($input) !== false) {
   print "FAILED.\n";
   exit(1);
  }
  print "OK.\n";
 }
}
$__disable_iiban_gmp_extension = false;

# === Icelandic (IS) kennitala without a calculated check digit ===
#  (individuals get such numbers since 2026-12-14, organisations still have a check digit)
#  The numbers of the individuals are the test numbers from
#  https://www.skra.is/folk/eg-i-thjodskra/um-kennitolur/kennitolur-an-vartolu/
$test_data = array(	# kennitala		# find	# verify	# set
			array('2811913049',	'',	'',		''),
			array('0209804299',	'',	'',		''),
			array('0404044400',	'',	'',		''),
			array('1005148220',	'',	'',		''),
			array('2412198560',	'',	'',		''),
			array('3003228340',	'',	'',		''),
			array('5510730339',	'3',	true,		'5510730339'),	# organisation, SWIFT registry example
			array('5510730349',	'3',	false,		'5510730339'),	# organisation, wrong check digit
             );
foreach($test_data as $this_test) {
 list($kennitala,$expected_find,$expected_verify,$expected_set) = $this_test;
 $input = iban_set_checksum('IS00015926007654' . $kennitala);
 if($expected_set !== '') { $expected_set = iban_set_checksum('IS00015926007654' . $expected_set); }
 print " - Icelandic national checksum for '$input'... ";
 $received = array(iban_find_nationalchecksum($input),iban_verify_nationalchecksum($input),iban_set_nationalchecksum($input));
 if($received !== array($expected_find,$expected_verify,$expected_set)) {
  print "FAILED (received " . json_encode($received) . ")\n";
  exit(1);
 }
 print "OK.\n";
}

# === CZ/SK account numbers that would need check digit 10 =======
#  (no valid national checksum exists: 'find' returns '', like for Norway, and 'verify' false)
#  CZ: base number 010000018x, SK: prefix 10001x
foreach(array('CZ' => '08000000000100000180','SK' => '08001000100000000000') as $country => $bban) {
 $input = iban_set_checksum($country . '00' . $bban);
 print " - national checksum of '$input'... ";
 if(iban_find_nationalchecksum($input) !== '' || iban_verify_nationalchecksum($input) !== false || iban_set_nationalchecksum($input) !== '') {
  print "FAILED.\n";
  exit(1);
 }
 print "OK.\n";
}

# === registry countries ======================================
# Countries listed as supported in README.md must be in the registry
$test_data = array('FK','LY','MN','SO');
foreach($test_data as $input) {
 print " - registry has '$input'... ";
 if(!in_array($input,iban_countries())) {
  print "FAILED.\n";
  exit(1);
 }
 else {
  print "OK.\n";
 }
}

# === IBAN check digits 00, 01 and 99 are invalid (ISO 13616: 02-98) =====
$test_data = array(
			      # input					# expected
			array('AD9700040039000139439012',		true),		# correct check digits 97
			array('AD0000040039000139439012',		false),		# 00 gives the same MOD97-10 result as 97
			array('AZ98AZRT38050019440010268002',		true),		# correct check digits 98
			array('AZ01AZRT38050019440010268002',		false),		# 01 gives the same MOD97-10 result as 98
			array('AE020200000030124176201',		true),		# correct check digits 02
			array('AE990200000030124176201',		false),		# 99 gives the same MOD97-10 result as 02
             );
$i=0;
foreach($test_data as $this_test) {
 print " - IBAN check digits test #$i... ";
 if(verify_iban($this_test[0]) !== $this_test[1] || iban_verify_checksum($this_test[0]) !== $this_test[1]) {
  print "FAILED.\n";
  exit(1);
 }
 print "OK.\n";
 $i++;
}

# === iban_find_nationalchecksum() always returns a string =====
#  (the French RIB key was returned as an integer when it was 10 or higher)
$test_data = array(
			      # input					# expected
			array('FR1420041010050500013M02606',		'06'),
			array('FR7630006000011234567890189',		'89'),		# was int(89)
			array('MC5811222000010123456789030',		'30'),		# was int(30)
             );
$i=0;
foreach($test_data as $this_test) {
 print " - national checksum find type test #$i... ";
 if(iban_find_nationalchecksum($this_test[0]) !== $this_test[1]) {
  print "FAILED.\n";
  exit(1);
 }
 print "OK.\n";
 $i++;
}

# === OO wrapper: methods with an optional IBAN argument ======
#  (Country(), Checksum() and NationalChecksum() ignored the argument before)
require_once(dirname(dirname(__FILE__)) . '/oophp-iban.php');
$myIban = new PHP_IBAN\IBAN('GB29NWBK60161331926819');
$test_data = array(
			      # method			# argument			# expected
			array('Country',		'',				'GB'),
			array('Country',		'BE68539007547034',		'BE'),
			array('Checksum',		'',				'29'),
			array('Checksum',		'BE68539007547034',		'68'),
			array('NationalChecksum',	'',				''),
			array('NationalChecksum',	'BE68539007547034',		'34'),
             );
$i=0;
foreach($test_data as $this_test) {
 print " - OO argument test #$i... ";
 if($myIban->{$this_test[0]}($this_test[1]) !== $this_test[2]) {
  print "FAILED.\n";
  exit(1);
 }
 print "OK.\n";
 $i++;
}

# === OO wrapper: SetChecksum() and SetNationalChecksum() return the corrected IBAN ===
print " - OO SetChecksum() test... ";
$myIban = new PHP_IBAN\IBAN('GB00NWBK60161331926819');
if($myIban->SetChecksum() !== 'GB29NWBK60161331926819' || $myIban->iban !== 'GB29NWBK60161331926819') {
 print "FAILED.\n";
 exit(1);
}
print "OK.\n";
print " - OO SetNationalChecksum() test... ";
$myIban = new PHP_IBAN\IBAN('BE68539007547000');
if($myIban->SetNationalChecksum() !== 'BE68539007547034' || $myIban->iban !== 'BE68539007547034') {
 print "FAILED.\n";
 exit(1);
}
print "OK.\n";

# Verify all of the example IBANs using the validate-list script
$example_ibans_dir = dirname(__FILE__) . '/example-ibans/';
if(!file_exists($example_ibans_dir) && is_dir($example_ibans_dir)) {
 print "Example IBANs library is missing, not found or is not a directory at '" . $example_ibans_dir . "'.\n";
 exit(99);
}
print "\nTesting example IBANs by country...\n";
if ($dh = opendir($example_ibans_dir)) {
 while (($file = readdir($dh)) !== false) {
  $file = $example_ibans_dir . '/' . $file;
  # only process files
  if(filetype($file) == 'file') {
   print ' - ' . basename($file) . '... ';
   $cmd = "php " . dirname(__FILE__) . '/validate-list.php ' . escapeshellarg($file);
   $output=array();
   exec($cmd,$output,$exit_code);
   if($exit_code !== 0) {
    print "FAILED.\n================ output was ===================\n";
    print join("\n",$output) . "\n";
    exit(1);
   }
   else {
    print "ok\n";
   }
  }
 }
 closedir($dh);
}
else {
 print "Failed to open example IBANs directory at '" . $example_ibans_dir . "'!";
 exit(99);
}

print "All tests passed.\n";
exit(0);
?>
