--TEST--
cycle collector frees pq objects
--SKIPIF--
<?php
include "_skipif.inc";
?>
--FILE--
<?php
echo "Test\n";

include "_setup.inc";

class Holder {
	public $conn;
	public function on() {}
}

$conn = new pq\Connection(PQ_DSN);
$keep = $conn->prepare("gc_keep", "SELECT 42");

for ($i = 0; $i < 20; ++$i) {
	$cycle = new stdClass;
	$cycle->self = $cycle;

	$listening = new pq\Connection(PQ_DSN);
	$listening->listen("gc_closure", function() use ($listening) {});
	$holder = new Holder;
	$holder->conn = $listening;
	$listening->listen("gc_method", array($holder, "on"));

	$txn = new pq\Transaction(new pq\Connection(PQ_DSN));
	$copying = new pq\Connection(PQ_DSN);
	$copying->exec("CREATE TEMPORARY TABLE gc_copy (i int)");
	$unconstructed = new ReflectionClass("pq\\Statement");

	$cycle->objects = array(
		$listening,
		$conn->exec("SELECT 1"),
		$conn->prepare("gc_stm_$i", "SELECT 1"),
		$conn->declare("gc_cur_$i", pq\Cursor::WITH_HOLD, "SELECT 1"),
		new pq\Cancel($conn),
		new pq\Types($conn),
		$txn,
		$txn->createLOB(),
		new pq\COPY($copying, "gc_copy", pq\COPY::FROM_STDIN),
		$unconstructed->newInstanceWithoutConstructor(),
		$keep,
	);

	unset($cycle, $listening, $holder, $txn, $copying);
	gc_collect_cycles();

	/* memory that was freed wrongly shows when it is handed out again */
	$churn = array();
	for ($j = 0; $j < 400; ++$j) {
		$churn[] = array(str_repeat("x", 8 + $j % 600), new stdClass);
	}
	unset($churn);
}

$keep->exec()->fetchCol($value);
printf("%d\n", $value);
?>
DONE
--EXPECT--
Test
42
DONE
