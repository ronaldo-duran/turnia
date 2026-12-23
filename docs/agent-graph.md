# Grafo del agente

Generado con `python scripts/draw_graph.py` desde `agent/`. No lo edites a mano.

```mermaid
---
config:
  flowchart:
    curve: linear
---
graph TD;
	__start__([<p>__start__</p>]):::first
	load_context(load_context)
	classify_intent(classify_intent)
	book(book)
	reschedule(reschedule)
	cancel(cancel)
	my_appointments(my_appointments)
	history(history)
	reminders(reminders)
	record_share(record_share)
	faq_rag(faq_rag)
	smalltalk(smalltalk)
	confirm_action(confirm_action)
	execute_action(execute_action)
	handoff(handoff)
	respond(respond)
	__end__([<p>__end__</p>]):::last
	__start__ --> load_context;
	book -.-> confirm_action;
	book -.-> respond;
	cancel -.-> confirm_action;
	cancel -.-> handoff;
	cancel -.-> respond;
	classify_intent -.-> book;
	classify_intent -.-> cancel;
	classify_intent -.-> faq_rag;
	classify_intent -.-> handoff;
	classify_intent -.-> history;
	classify_intent -.-> my_appointments;
	classify_intent -.-> record_share;
	classify_intent -.-> reminders;
	classify_intent -.-> reschedule;
	classify_intent -.-> respond;
	classify_intent -.-> smalltalk;
	confirm_action -.-> book;
	confirm_action -.-> cancel;
	confirm_action -.-> execute_action;
	confirm_action -.-> faq_rag;
	confirm_action -.-> handoff;
	confirm_action -.-> history;
	confirm_action -.-> my_appointments;
	confirm_action -.-> record_share;
	confirm_action -.-> reminders;
	confirm_action -.-> reschedule;
	confirm_action -.-> respond;
	execute_action -.-> book;
	execute_action -.-> handoff;
	execute_action -.-> reschedule;
	execute_action -.-> respond;
	faq_rag -.-> confirm_action;
	faq_rag -.-> respond;
	handoff --> respond;
	history -.-> respond;
	load_context --> classify_intent;
	my_appointments -.-> respond;
	record_share -.-> confirm_action;
	record_share -.-> respond;
	reminders -.-> respond;
	reschedule -.-> confirm_action;
	reschedule -.-> handoff;
	reschedule -.-> respond;
	smalltalk -.-> respond;
	respond --> __end__;
	confirm_action -.-> confirm_action;
	classDef default fill:#f2f0ff,line-height:1.2
	classDef first fill-opacity:0
	classDef last fill:#bfb6fc
```
