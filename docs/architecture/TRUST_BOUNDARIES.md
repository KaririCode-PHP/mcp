# Trust boundaries

Who is trusted with what when a model calls a tool of your application, and what happens between its request and its
answer. [KC-AI-007](../spec/KC-AI-007.md) has the requirements behind it, and [SECURITY.md](../../SECURITY.md) the
threats and their tests.

## Who is trusted with what

| Part | Trusted with | Not trusted with |
| --- | --- | --- |
| The model | Nothing. It proposes a tool and its arguments | A permission. A proposal is data |
| The client | The key of an effect. It creates one for each effect that it intends, and keeps it until it has the answer | Who the caller is, which tenant it is for and what it may do. Its name and its capabilities are its own words |
| Your application | The caller, the rules, the rate, the log, and the tools, which are its code and have its rights | |
| The database | The key, the effect and the result, in one transaction | |
| The host | The start of the server under its supervisor, with the credential in the environment | |
| The supervisor | The end of a server that passes a limit | What a message says. It passes the bytes on and reads none of them |

Four things are kept apart: what a model proposed, what your rules decided, what a tool did, and what its result says.
That somebody is signed in is not a permission. That a handler ran does not make its result true.

## The steps of a call

1. **Read the message.** One whole line, within the limits of bytes and names, is read as strict JSON. The request has
   to name the revision and the capabilities of its client.
2. **Find the caller.** Your application says who is there. For nobody, and for an anonymous identity, there is no tool.
3. **Find the tool.** The name selects a registered tool that your rules allow this caller. A tool that is hidden and
   one that does not exist have the same answer.
4. **Look at the key.** A tool with an effect needs the extension, and a key in its form.
5. **Count.** Your rate limiter counts the call for the person and the tenant together.
6. **Record the start.** A call that cannot be recorded goes no further.
7. **Read the arguments** as the input type of the tool. Nothing is converted, and a name that the type does not have is
   refused.
8. **Decide.** Your rules see the caller, the tool and the input. A deadline that passed ends the call here too, and so
   does a cancellation of an effect.
9. **Claim the key,** for a tool with an effect. A transaction begins and claims it, which can wait for another call
   with the same key. After that the caller is found and the rules are asked once more. A no undoes the claim.
10. **Run.** The handler runs, or the stored result of an earlier call is read.
11. **Check the result** against the output type and the limit of bytes. The one of an effect is stored with its key,
    and the transaction commits.
12. **Record the end,** with the outcome.
13. **Ask whether the process is healthy.** On a no the client reads an internal error, and the server ends.
14. **Answer,** unless the client cancelled the request.

A refusal in the first nine steps means that no handler runs. The client reads the refusal, and
[The log](../../README.md#the-log) says which refusals have a record.

[A call in your own process](../../README.md#call-a-tool-in-the-same-process) has the steps 7 to 11. The others are the
work of your application there.

## The process

The credential belongs to the process, and the rights do not. They are looked up for each message, because a server
lives as long as its client.

The protocol has its own copies of standard input and output. The numbers 0 and 1 lead to nothing and to standard error
before the rest of the application is loaded, so what PHP, a tool or a child process prints never becomes a message. It
is on standard error as it was printed, and nobody takes a secret out of it. A child process inherits the copies, so one
that a tool leaves behind ends the server ([ADR-006](../adr/ADR-006-supervised-process.md)).

The description of a tool is a text for a model. Nothing here runs it, and nothing in it is a rule.

## Tenants

The tenant comes from the claim `tenant_id` of the identity, or from the claim that you name. A tenant among the
arguments is refused, unless the tool declares such a member. Then it is an input that your rules see, and no right.

The rate, the key of an effect and the records name the tenant beside the person. The list of the tools is made for the
caller of the message. It is marked as private and stale, so that no client keeps it for somebody else.

## Effects that nobody is sure about

A cancellation, a closed connection and the end of a server do not undo an effect. Its transaction says whether it
happened. When the client asks again with the same key, it reads that the effect ran, with the stored result, or the
effect runs now because it had not happened.

An effect outside your database, such as an order at another company, is in no transaction with its key. When its answer
is lost it stays `unknown`, and nothing runs under this key before your application found out what happened. A deadline
is not an answer, and nothing here tries such an effect again by itself.

## HTTP

There is no transport over HTTP. One would have to meet KC-AI-007-R11.
