# Exception 3 dependency compatibility

Historical record. From 2.2.0 on, the package requires `kariricode/exception` ^3.0 only.

Incremental evidence for PR #5, based on
`63f595932ed42eb71fb593fbb121e6d06538cf8e`. This record does not
replace the §29.4 release quality record or certify admission.

The runtime requirement is widened to `^2.1.14 || ^3.0`. Composer
2.11.4 installed the original locked Contract 2.16.1 and Exception
2.1.14, then independently resolved the released Contract 2.17.3 and
Exception 3.0.0 distributions, references
`164b0efea7bbc49ad2a3996403176c5dca50af55` and
`23537b11467fea7427a03f821bc7e99fbe394862` respectively. The committed
lock retains its original package versions.

With PHP 8.4.29 and DevKit 1.14.2 (PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`),
both resolutions passed 1,163 tests and 157,453 assertions without skips.
PHPStan at max level and Psalm at level 1 passed, with 100% type
inference. Both runtime Composer audits reported no advisories.

The existing conformance assertion now checks the precise widened
constraint. Style, complexity (372 methods, no accepted breaches),
algorithmic audit (71 files, zero findings), documentation verification,
14 executable examples, and secret scan passed. Specification check
reports seven passes and one warning: the package still declares 4.8.1
while this DevKit checks against 4.10.3.

The disposition of the instruction benchmark remains not applicable:
as recorded by QD-V480 and E-078, the component declares no benchmark or
request-path performance claim. No runtime source or workload changed.
The existing CI and remaining admission requirements, including fresh G6
evidence, must be satisfied before release. This is not an assertion of
new ARFA or ASVS certification.
