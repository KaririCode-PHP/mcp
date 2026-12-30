# Security Policy: kariricode/mcp

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, level 2 (`extra.kariricode.asvs` in `composer.json`),
with three requirements of level 3: for a message that two programs read (V1.5.3), for a right that is taken away (V8.3.2)
and, in part, for a right that goes while a call waits (V15.4.2). KaririCode Specification V4.12.0 §12, §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's published material. An upstream flaw is in scope even
if it was first found in an application. Use synthetic data in reports. Do not send credentials, customer data or production
dumps.

Application teams review their integrations and operate their own deployments. This policy does not offer incident response
for third-party systems, a fixed service level, or any additional warranty. It does not change the applicable license,
separate written agreements, or rights and obligations under applicable law. This policy is not permission to test any
system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected version and a minimal
reproduction. Do not open a public issue for a vulnerability.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime dependency or in the tools that build a
release is corrected within these calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is acknowledged within 7 days and triaged
within 14, in private, and disclosure is coordinated. A stricter deadline of another policy comes first. An exception records
its reason, the mitigation, an owner and an expiry date.

Without a vulnerability, a runtime dependency and a tool that builds a release are updated with the next release, at the
latest after 180 days.

## Supported Versions

| Version | Status |
|---|---|
| 0.1.x | Supported. Experimental: a correction may change the API |

## Threat Model

The library lets a program that it does not trust ask for work in your application. What it protects are two rules. A tool
does nothing that the person behind the client may not do at that moment, and an effect that was asked for once does not
happen twice.

Trusted are the code of your application with its tools, the identity that it finds, its database, and the host that starts
the process. Not trusted are the client, the model behind it and everything that they send: names, arguments, keys,
metadata and declared capabilities.

```text
client ─► stdin ─► codec ─► typed arguments ─► your rules ─► key, effect and result in one transaction ─► checked result ─► stdout
                                                  ▲
your application ─► the person and the tenant, for every message again
host ─► supervisor around the process: time, memory, writing and child processes
tool and its child processes ─► stderr, limited and not redacted
```

| Threat | Control in this package | What remains with you | ASVS 5.0 |
|---|---|---|---|
| A message gives itself a tenant, a role or an identity | They come only from the identity that your application finds. A name that a tool does not declare is refused, and your rules see the names that it does | Find the right person. The credential is in the environment of the process, and every child process inherits it | V8.3.1, V8.4.1 |
| A person finds or calls a tool that is not for them | The list has only what your rules allow, and each call asks them again with its input. A hidden tool answers like one that does not exist. A rule that fails denies | Decide with the input too, and not only with the name of the tool. The time of an answer is not made equal. While your rules fail, a hidden tool reads `Internal error.` and an unknown one does not | V8.2.1, V8.2.2 |
| A right that was taken away, also while a call waits for its key | Nothing keeps a decision. The person is found and the rules are asked for each message, before the key is looked up and again when its claim returned. A no undoes the claim, and no stored result is read | Look up the rights of now. On PostgreSQL under `REPEATABLE READ` or `SERIALIZABLE`, read them through another connection than the one of the transaction. A right that goes after the handler started does not stop it: where it has to hold until the commit, read it with a lock | V8.3.2, V15.4.2 |
| A call that is sent again, or twice at once, runs its effect twice | The key, the digest of the request, the effect and the result are one transaction, for one person of one tenant. The result can expire, and the key cannot | An effect outside that database can stay `unknown`. Find out what happened, and settle it. Two people who ask for one seat have two keys: that needs a lock or a unique index of yours | V2.3.3, V2.3.4 |
| The database ends the transaction under a tool, or cannot undo it | What the tool still writes does not stay without its key. After each request the server asks you whether the process can serve another one, and on a no it ends with its connection | Give `healthy` a check that asks the connection. A transaction of your own in the place of `PdoStore::transactional()` has to do the same | V2.3.3, V16.5.3 |
| A key is used for another request | The digest of the tool and its arguments is compared before anything runs | Nothing | V2.3.3 |
| Two programs read one message as two requests | One strict reader refuses a repeated name. No value is converted, the schemas are closed at every depth, and a test compares them with an independent validator | A number with a fraction is the nearest double. Use a text for an exact identifier | V1.5.3, V2.2.1, V15.3.3, V15.3.5 |
| A message that was cut starts a tool | Only a whole line that reads as one object gets further | Nothing | V16.5.3 |
| A client floods the server, or a tool does not end | Limits for lines, bytes, names, results and writing, a rate for each person of each tenant, and a supervisor that ends the process with what it started | Start every server under `mcp-supervise`. It looks every 50 ms while a call runs and stops accidents. It does not find a process that left its parent, cleared its environment and closed all that it got. The rate does not count the list, a message that the protocol refuses, or a call to a tool that the person does not have. Each of the last two leaves a record, so limit the size of the log. Against an attack, use a container with limits of the kernel | V2.4.1, V15.1.3, V15.2.2 |
| Nobody can tell who called what | One record before a tool starts, with the tool, the person, the tenant and the trace, and one with the outcome. Refused calls have a record too, and a call that cannot be recorded does not start | Keep the log where the callers cannot change it. A message that the protocol refuses has a record too, which names neither the tool nor the person, so let your logger add the process. One that is cancelled before it starts has none | V16.2.1, V16.3.2, V16.3.3 |
| An answer or the log tells more than it should | The texts are fixed. A result is checked against its type. A failure of the server reads `Internal error.`, and the log has its class and its place, without its message | A tool can print, and that goes to standard error as it is. `clientMessage()` reaches the client | V16.2.5, V16.3.4, V16.5.1 |
| What a tool or a child process prints lands among the messages | The protocol has its own copies of the two streams, and the numbers 0 and 1 lead elsewhere | A child inherits the copies while the server lives | None |

These are outside of what the library can do:

- **Instructions inside a result.** A text that a tool returns can tell the model to do something. The library returns data
  and prevents nothing. The client decides what a model may do with it.
- **A hostile tool.** A tool is code of your application, and runs with its rights.
- **An effect outside your database.** It is in no transaction with the key.

## ASVS 5.0

The controls above map to these tests. A conformance test checks that each of them exists.

| Requirement | Control | Tests |
|---|---|---|
| V1.1.1 | A message is decoded once, and its values are checked after that | `MessageReaderTest::aTextIsDecodedOnce`, `ToolCallTest::theWayARequestIsWrittenDoesNotChangeIt` |
| V1.2.3 | JSON from an encoder | `MessageWriterTest::aTextStaysInItsPlace` |
| V1.4.2 | Numbers with bounds | `LimitsTest::eachLimitHasARange`, `SupervisorLimitsTest::aLimitOutOfItsRangeIsRefused`, `ShapeTest::aShapeIsASchemaAndTheRuleThatRuns` |
| V1.5.3, V2.2.1, V15.3.3, V15.3.5 | One reading of a message, closed types, no conversion | `FailClosedTest::aRepeatedNameIsNotResolved`, `FailClosedTest::anArgumentThatNamesATenantStopsBeforeAnythingIsTouched`, `FailClosedTest::aValueIsNotTurnedIntoAnotherType`, `ShapeTest::aShapeIsASchemaAndTheRuleThatRuns`, `TypedObjectTest::theSchemaHasEveryObjectInItsPlaceAndClosed`, `TypedObjectTest::aValueThatDoesNotFitIsRefusedByItsRule`, `TypedObjectTest::aTypeThatTheTwoSidesCannotBothExpressIsRefused`, `ShapeTest::aPatternThatTwoReadersCouldUnderstandInTwoWaysIsRefused`, and the comparison in [proof/m1](proof/m1/README.md) |
| V2.3.3 | A key belongs to one request | `FailClosedTest::aKeyOfAnotherRequestIsAConflictAndRunsNothing`, `RequestDigestTest::anotherToolIsAnotherRequest`, `ToolCallTest::theWayARequestIsWrittenDoesNotChangeIt` |
| V2.3.3, V2.3.4 | One transaction, once | `RestartTest::aServerThatDiesAfterTheCommitLeavesTheResultForTheRepeatedCall`, `RestartTest::aServerThatDiesBeforeTheCommitLeavesNothing`, `OnceInTransactionTest::aToolThatGoesOnAfterItsTransactionEndedHasNoSecondEffect`, `OnceInTransactionTest::aClaimThatIsLostUndoesTheEffect`, `OnceInTransactionTest::aStoreThatCommitsByItselfIsRefused`, `TwoServersTest::aServerThatWaitedGoesOnForACallerThatKeptItsRight`, `ToolCallTest::anExpiredResultNeverRunsTheEffectAgain`, `ToolCallTest::anUnknownOperationRunsNothingUntilItIsReconciled`, `ToolCallTest::aResultThatDoesNotFitUndoesTheEffect`, `CommandTest::aSupervisedEndLosesNoEffect` |
| V2.4.1, V15.1.3, V15.2.2 | The rate and the limits, which the README describes | `ToolCallTest::theRateIsOfTheCaller`, `ToolCallTest::aResultThatIsTooLargeDoesNotLeave`, `ToolCallTest::theTextOfARefusalHasTheLimitOfAResult`, `ToolCallTest::nothingStartsAfterTheDeadline`, `StdioServerTest::aLineThatIsTooLongIsDroppedAndTheNextOneIsServed`, `StdioServerTest::aMessageWithTooManyNamesIsNotRead`, `FramesTest::aReaderThatTakesALittleNowAndThenHasOneTimeForAll`, `SupervisorTest::aCallThatDoesNotEndIsEnded`, `SupervisorTest::aServerThatTakesTooMuchMemoryIsEnded`, `SupervisorTest::aServerThatWritesTooMuchIsEnded`, `SupervisorTest::aServerThatStartsTooManyProcessesIsEndedWithThem`, `SupervisorTest::aDaemonCountsAsAChild`, `CommandTest::aServerThatPassesALimitIsEndedWithAllThatItStarted`, `CommandTest::aServerThatDoesNotEndAfterItsInputIsEndedInTime` |
| V8.2.1, V8.2.2 | The tools of this person, for this input | `ToolCallTest::theListHasOnlyWhatTheCallerMayCallNow`, `ToolCallTest::aHiddenToolAnswersLikeAnUnknownOne`, `ToolCallTest::theLastDecisionIsTheOneOverTheInput`, `ToolCallTest::anAuthorityThatFailsDenies`, `AuthorizerAuthorityTest::aPolicyDecidesTheActionOfTheToolWithTheInputOfTheCall` |
| V8.3.1 | The identity comes from the application | `FailClosedTest::anArgumentThatNamesATenantStopsBeforeAnythingIsTouched`, `FailClosedTest::aTenantInTheArgumentsGivesNoRight`, `ModernRequestsTest::aValidRequestIsNotAGrant`, `ToolCallTest::withoutAnIdentityThereIsNoTool`, `ToolCallTest::aCallerThatCannotBeFoundGetsNothing` |
| V8.3.2, V15.4.2 | A right that ends | `ToolCallTest::whoLostTheAccessWhileTheServerRunsGetsNothingMore`, `ToolCallTest::aRepeatedCallIsDecidedAgainBeforeTheStoredResultIsRead`, `ToolCallTest::aCallerThatChangesDuringTheCallIsRefused`, `LostWhileWaitingTest::aCallerWithoutTheRightStartsNoEffectAndLeavesNoKey`, `LostWhileWaitingTest::aCallerWithoutTheRightReadsNoStoredResult`, `LostWhileWaitingTest::aDecisionThatFailsStartsNoEffectAndLeavesNoKey`, `TwoServersTest::aServerThatWaitedDoesNothingForACallerWithoutTheRight`, `TwoServersTest::aServerThatWaitedForTheLossOfTheRightDoesNothing`, `InProcessCallTest::whoIsSomebodyElseWhenTheClaimReturnedRunsNothing` |
| V8.4.1 | One tenant | `ToolCallTest::aKeyIsOfOneCallerOfOneTenant`, `ToolCallTest::oneSubjectInTwoTenantsIsTwoCallers`, `OnceInTransactionTest::aCallerWithoutATenantHasNoKeys`, `AccessTest::anotherCallerThanTheOneOfTheCallIsRefusedWithoutAskingTheAuthority` |
| V11.2.1, V11.4.1, V11.4.3 | SHA-256 of PHP | `RequestDigestTest::itIsTheSha256OfTheCanonicalRequest` |
| V16.2.1, V16.3.2 | The records of a call | `ToolCallTest::aCallIsRecordedBeforeItsToolStarts`, `ToolCallTest::aCallThatCannotBeRecordedDoesNotStart`, `ToolCallTest::aRefusedCallIsRecordedWithItsCallerAndItsTrace`, `CommandTest::aCallThatIsCutLeavesTheRecordOfItsStartAndTheReason`, `EpochTest::whatAServerWroteBeforeItDiedIsDelivered` |
| V16.3.3 | A record of each message and of each call that was refused | `RefusedMessageTest::itHasOneRecordWithTheReasonAndNoTextOfItsClient`, `RefusedMessageTest::aCallThatHasItsOwnRecordGetsNoOther`, `StdioServerTest::aLineThatIsTooLongIsDroppedAndTheNextOneIsServed`, `ToolCallTest::aRefusedCallIsRecordedWithItsCallerAndItsTrace`, `ToolCallTest::theRateIsOfTheCaller` |
| V16.2.5, V16.3.4, V16.5.1 | Texts without data | `ToolCallTest::theLogTellsWhoCalledWhatAndHowItEndedAndNothingElse`, `ToolCallTest::aFaultOfTheServerIsNoRefusalWhateverTextItHas`, `StdioServerTest::whatFailsIsLoggedWithoutItsMessage`, `ExceptionShapeTest::theSentenceOfARuleDoesNotVary` |
| V16.5.3 | A failure starts nothing | `FailClosedTest::argumentsThatWereCutEnterNoHandler`, `FramesTest::eofDuringDiscardNeverYieldsATruncatedSecondFrame`, `StdioServerTest::aServerThatCannotServeAnotherMessageAnswersAndEnds`, `OnceInTransactionTest::aServerWhoseTransactionStaysOpenAnswersAndEnds`, `EpochTest::missingOrInvalidStartupFailsClosed`, `PulseTest::untrustedOrMissingAcknowledgementStopsTheServer` |

The refusals among them are in the group `fail-closed`, which `composer security` runs on its own. That two servers with
one key run one effect is also tested in `kariricode/idempotency`, on each database.

### The other requirements of levels 1 and 2

Every requirement of levels 1 and 2 is in the table above or in this one. `AsvsMapTest` finds one that is missing or in
both.

| Requirements | Where they belong |
|---|---|
| V15.1.1, V15.1.2, V15.2.1 | In this document and in CI: [the times for a correction](#risk-based-remediation-targets), the inventory and the audits of the [supply chain](#supply-chain) |
| V1.1.2, V1.2.1, V1.2.2, V1.3.1, V1.3.3–V1.3.5 | Of the client: how a text of a tool is cleaned and escaped before a page, a header or an address shows it. The library writes it as a value of JSON and changes nothing in it |
| V1.2.4, V1.3.6, V13.1.1, V13.2.4, V13.2.5, V15.3.2 | Yours: the statements and the calls of your tools, and which systems they may reach. The library writes no statement and opens no connection |
| V2.1, V2.2.2, V2.2.3 | Yours: the rules for your own data, also for values that belong together. The rules of the library are in [KC-AI-007](docs/spec/KC-AI-007.md), and every message is checked in the server |
| V2.3.1, V2.3.2 | Yours: the steps and the limits of your business. A call is one step, and the library knows no order between two calls |
| V8.1, V8.2.3 | Yours: your rules, and which fields of a result a person may see. Your rules decide about a tool and its input, and not about a part of its result |
| V11.1 | Yours: the inventory and the life of your keys. The library has none, and SHA-256 is its only algorithm |
| V11.2.2 | In a release of the library: SHA-256 is fixed in the code, and only compares a repeated request with the first one of its key. After a change, the repeat of an older request is refused for good, because a key never runs out, so no effect runs twice. `kariricode/idempotency` finds a key by SHA-256 too: a release that changes that has to carry the older keys over. Nothing has to be encrypted again |
| V11.5.1 | Yours: the ids and the keys that nobody should guess. The supervisor draws the mark of its processes from `random_bytes(16)`, and it is no secret |
| V13.2.1–V13.2.3, V13.3, V13.4 | Yours: the credential that you give to the process, the logins of your tools, the store of your secrets, and the settings of the computer |
| V14.1, V14.2.1–V14.2.4 | Yours: which data a client and the model behind it may see, and how long a stored result is kept |
| V15.2.3 | Yours: install with `--no-dev`. The package brings neither its tests nor its tools |
| V15.3.1, V15.3.4, V15.3.7 | Yours: a tool returns the fields that its result type has, so leave out what nobody needs. There is no address of a caller and no request parameter |
| V16.1, V16.2.2–V16.2.4, V16.3.1, V16.4 | Yours: the logger that you pass, with its clock, its format, its place and its rights. The library writes the records that [the README](README.md#the-log) lists to it |
| V16.5.2 | Yours: what a tool does when a service behind it does not answer |
| V1.2.5–V1.2.9, V1.3.2, V1.3.7–V1.3.11 | Not applicable: the server starts no program from a message, runs no text as code, and builds no pattern, format, template, mail, LDAP, XPath, LaTeX, JNDI or memcache text from data. `mcp-supervise` starts the one command of its own command line, without a shell |
| V1.4.1, V1.4.3 | Not applicable: PHP manages the memory |
| V1.5.1, V1.5.2 | Not applicable: it reads no XML and no serialized PHP value |
| V3, V14.3, V15.3.6 | Not applicable: it has no page, no cookie and no code for a browser |
| V4, V5 | Not applicable: messages come over standard input and not over HTTP. It takes and serves no file |
| V6, V7, V9, V10 | Not applicable: it has no account, password, session, access token or OAuth role. Who asks comes from your application |
| V11.2.3, V11.3, V11.4.2, V11.4.4, V11.6.1 | Not applicable: it encrypts and signs nothing, stores no password and derives no key |
| V12 | Not applicable: it opens no network connection |
| V17 | Not applicable: it has no WebRTC |

## Supply Chain

- Runtime dependencies are `kariricode/contract` (the interfaces that the libraries share), `kariricode/exception` (the
  bases of the exceptions), `kariricode/serializer` (strict and canonical JSON) and `psr/log` (the interface of the logger).
  `kariricode/openapi`, `kariricode/authorization` and `kariricode/idempotency` are suggested, for the adapters. The library
  opens no network connection. `mcp-supervise` starts the command that you give it, and reads `/proc`.
- `composer.lock` is committed and resolved from Packagist, with no path repository and no quality tool in `require-dev`.
- `composer security` validates the manifest, audits the lock and the lock of the tools (`.kcode/composer.lock`) for
  advisories, scans the tree for secrets and runs the tests of the refusals.
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`). CI keeps it as a build artifact.
- The tools are pinned in `devkit.php`. CI installs the kcode release that `.github/workflows/ci.yml` names, after it checked
  the signature of its tag, its SHA-256 and its attestation. Every action is pinned by its full commit SHA, and every
  database by the digest of its image. Pull requests get a dependency review.
- The official SDK of MCP, its conformance framework and the validator of the schemas belong to the comparisons in `proof/`.
  They have locks of their own, which CI audits, and are not a part of the package.
- Release tags are signed by the maintainer (Specification V4.12.0 §32).

## Hardening checklist for applications

- Start every server under `mcp-supervise`, with `setpriv` in front of it. Set the limits near to what your tools need, and
  `--processes=0` when no tool starts a program.
- Run the server as a user of its own, and give its database login only the rights that its tools need.
- Give each person a credential of their own that you can take away, and check it at each message. A client keeps it in its
  configuration.
- Decide with the input of the call. A person who may pay invoices may not pay each one.
- Share the store of the rate limiter between the servers, because each client has a process of its own.
- Give the driver of the database a time limit.
- Let no tool take a path, a URL or a command from its arguments, unless it compares it with a list of yours.
- Put no secret and no text of a driver into a result or into `clientMessage()`.
- Look at the records `MCP request failed`, and at a call that started and has no second record.
- Practise the case `unknown`: find out what happened to an effect, and settle its key.
